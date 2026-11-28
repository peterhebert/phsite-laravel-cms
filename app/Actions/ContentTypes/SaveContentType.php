<?php

declare(strict_types=1);

namespace App\Actions\ContentTypes;

use App\Exceptions\ContentTypeRuleException;
use App\Models\Content;
use App\Models\ContentType;
use App\Models\Language;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SaveContentType
{
    private const OFFENDER_LIMIT = 10;

    /**
     * Create or update a content type (spec 04 section 3.1). An index type never has a parent type, parent
     * types cannot form cycles, and existing contents must still satisfy the parent rules afterwards.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     * @throws ValidationException
     * @throws ContentTypeRuleException
     */
    public function handle(?ContentType $type, array $data): ContentType
    {
        Gate::authorize('manage-structure');

        $validated = Validator::make(
            [...$data, 'handle' => $type instanceof ContentType ? $type->handle : ($data['handle'] ?? null)],
            [
                'handle' => $type === null
                    ? ['required', 'string', 'max:50', 'regex:/^[a-z][a-z0-9_]*$/', Rule::unique('content_types', 'handle')]
                    : ['required'],
                'label' => ['required', 'array'],
                'label.'.Language::defaultCode() => ['required', 'string', 'max:255'],
                'label.*' => ['nullable', 'string', 'max:255'],
                'template' => ['required', 'string', 'max:100', 'regex:/^content\.[a-z][a-z0-9_]*$/'],
                'parent_type_id' => ['nullable', 'integer', Rule::exists('content_types', 'id')],
                'is_index' => ['boolean'],
                'show_on_home' => ['boolean'],
                'in_feed' => ['boolean'],
                'children_in_menu' => ['boolean'],
                'has_blocks' => ['boolean'],
            ],
        )->validate();

        $isIndex = (bool) ($validated['is_index'] ?? false);
        $parentTypeId = $isIndex ? null : ($validated['parent_type_id'] ?? null);

        if ($type !== null) {
            $this->assertNoCycle($type, $parentTypeId);
            $this->assertExistingContentsStillValid($type, $isIndex, $parentTypeId);
        }

        return DB::transaction(function () use ($type, $validated, $isIndex, $parentTypeId): ContentType {
            $type ??= new ContentType(['handle' => $validated['handle']]);

            $type->fill([
                'template' => $validated['template'],
                'is_index' => $isIndex,
                'parent_type_id' => $parentTypeId,
                'show_on_home' => (bool) ($validated['show_on_home'] ?? true),
                'in_feed' => (bool) ($validated['in_feed'] ?? true),
                'children_in_menu' => (bool) ($validated['children_in_menu'] ?? true),
                'has_blocks' => (bool) ($validated['has_blocks'] ?? false),
            ]);
            $type->setTranslations('label', array_filter(
                $validated['label'],
                fn (mixed $label): bool => is_string($label) && trim($label) !== '',
            ));
            $type->save();

            return $type;
        });
    }

    private function assertNoCycle(ContentType $type, ?int $parentTypeId): void
    {
        $visited = [];

        for ($id = $parentTypeId; $id !== null; $id = ContentType::query()->whereKey($id)->value('parent_type_id')) {
            if ($id === $type->id || in_array($id, $visited, true)) {
                throw new ContentTypeRuleException(__('cms.exceptions.content_type_cycle'));
            }

            $visited[] = $id;
        }
    }

    private function assertExistingContentsStillValid(ContentType $type, bool $isIndex, ?int $parentTypeId): void
    {
        $offenders = [];

        if ($parentTypeId !== null) {
            $offenders = Content::query()->where('content_type_id', $type->id)
                ->where(fn ($q) => $q->whereNull('parent_id')->orWhereDoesntHave('parent', fn ($p) => $p->where('content_type_id', $parentTypeId)))
                ->orderBy('id')->limit(self::OFFENDER_LIMIT)->pluck('id')->all();
        } else {
            $offenders = Content::query()->where('content_type_id', $type->id)
                ->whereHas('parent.type', fn ($t) => $t->where('is_index', true)->where('id', '!=', $type->id))
                ->orderBy('id')->limit(self::OFFENDER_LIMIT)->pluck('id')->all();
        }

        if ($offenders === [] && $type->is_index !== $isIndex) {
            $offenders = Content::query()
                ->whereHas('parent', fn ($p) => $p->where('content_type_id', $type->id))
                ->when($isIndex, fn ($q) => $q->whereHas('type', fn ($t) => $t->whereNull('parent_type_id')))
                ->orderBy('id')->limit(self::OFFENDER_LIMIT)->pluck('id')->all();
        }

        if ($offenders !== []) {
            throw new ContentTypeRuleException(__('cms.exceptions.content_type_offenders', ['ids' => implode(', ', $offenders)]));
        }
    }
}
