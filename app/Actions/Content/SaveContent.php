<?php

declare(strict_types=1);

namespace App\Actions\Content;

use App\Actions\Fields\SaveCustomFieldValues;
use App\Actions\Tags\SyncContentTags;
use App\Exceptions\ContentTypeRuleException;
use App\Models\Content;
use App\Models\ContentType;
use App\Models\Language;
use App\Models\User;
use App\Rules\ContentParentValidator;
use App\Services\NavTree;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SaveContent
{
    public function __construct(
        private readonly ContentParentValidator $parents,
        private readonly SaveContentTranslation $translations,
        private readonly RebuildContentPaths $rebuild,
        private readonly SaveCustomFieldValues $customFields,
        private readonly SyncContentTags $tags,
        private readonly NavTree $nav,
    ) {}

    /**
     * Create or update a content with all its locales in one transaction (spec 04 section 4.1).
     * Absent keys are left untouched on update: `parent_id`, `translations`, `tags`, `fields`.
     *
     * @param  array{content_type_id?: int, parent_id?: int|null, user_id?: int|null, show_in_nav?: bool, tags?: array<int, int|string>, fields?: array<string, mixed>, translations?: array<string, array<string, mixed>>}  $data
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $actor, ?Content $content, array $data): Content
    {
        $gate = Gate::forUser($actor);
        $content === null ? $gate->authorize('create', Content::class) : $gate->authorize('update', $content);

        $translations = $data['translations'] ?? [];

        if ($content === null && ! isset($translations[Language::defaultCode()])) {
            throw ValidationException::withMessages(['translations' => __('cms.content.default_translation_required')]);
        }

        $isNew = $content === null;

        $result = DB::transaction(function () use ($actor, $content, $data, $translations, $isNew): Content {
            $content = $this->saveStructure($actor, $content, $data, array_keys($translations));
            $parentChanged = ! $isNew && $content->wasChanged('parent_id');
            $before = $content->translations()->pluck('path', 'locale')->all();

            foreach ($translations as $locale => $values) {
                $this->translations->handle($content, (string) $locale, $values);
            }

            if (array_key_exists('tags', $data)) {
                $this->tags->handle($content, $data['tags']);
            }

            $this->saveFields($content, $data, $translations);

            $after = $content->translations()->pluck('path', 'locale')->all();

            if ($parentChanged || (! $isNew && $before !== $after)) {
                $this->rebuild->handle($content);
            }

            return $content;
        });

        $this->nav->flush();

        return $result->refresh();
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<int|string>  $submittedLocales
     */
    private function saveStructure(User $actor, ?Content $content, array $data, array $submittedLocales): Content
    {
        $isNew = $content === null;
        $typeId = (int) ($data['content_type_id'] ?? $content?->content_type_id);
        $type = ContentType::query()->find($typeId)
            ?? throw ValidationException::withMessages(['content_type_id' => __('cms.content.type_missing')]);

        if (! $isNew && $content->content_type_id !== $type->id && $content->children()->withTrashed()->exists()) {
            throw new ContentTypeRuleException(__('cms.content.type_has_children'));
        }

        $parentId = array_key_exists('parent_id', $data) ? $data['parent_id'] : $content?->parent_id;
        $parent = $parentId === null ? null : Content::withTrashed()->find($parentId);
        $locales = array_values(array_unique([
            ...array_map('strval', $submittedLocales),
            ...($isNew ? [] : $content->translations()->pluck('locale')->all()),
        ]));

        $this->parents->assert($content, $type, $parent, $locales);

        $content ??= new Content(['user_id' => $data['user_id'] ?? $actor->id]);
        $content->fill([
            'content_type_id' => $type->id,
            'parent_id' => $parent?->id,
            'show_in_nav' => (bool) ($data['show_in_nav'] ?? $content->show_in_nav ?? true),
        ]);

        if (! $isNew && array_key_exists('user_id', $data) && $data['user_id'] !== null) {
            $content->user_id = (int) $data['user_id'];
        }

        if (! $content->exists || $content->isDirty('parent_id')) {
            $content->position = $this->nextPosition($parent?->id);
        }

        $content->save();

        return $content;
    }

    private function nextPosition(?int $parentId): int
    {
        return 1 + (int) Content::withTrashed()->where('parent_id', $parentId)->max('position');
    }

    /**
     * Custom field values go through SaveCustomFieldValues (spec 03 section 3.7) once the translation rows exist.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, array<string, mixed>>  $translations
     */
    private function saveFields(Content $content, array $data, array $translations): void
    {
        $translatable = collect($translations)
            ->filter(fn (array $values): bool => array_key_exists('fields', $values))
            ->map(fn (array $values): array => (array) $values['fields'])
            ->all();

        if (! array_key_exists('fields', $data) && $translatable === []) {
            return;
        }

        $this->customFields->handle($content, (array) ($data['fields'] ?? []), $translatable);
    }
}
