<?php

declare(strict_types=1);

namespace App\Rules;

use App\Exceptions\InvalidParentTypeException;
use App\Exceptions\MissingParentTranslationException;
use App\Exceptions\ParentCycleException;
use App\Models\Content;
use App\Models\ContentTranslation;
use App\Models\ContentType;
use Illuminate\Validation\ValidationException;

/**
 * Server-side parent rules (spec 04 section 4.2). Always re-reads the parent from the database,
 * never trusting submitted state.
 */
class ContentParentValidator
{
    /**
     * @param  list<string>  $locales  locales that will exist for the content; the parent needs each of them
     *
     * @throws InvalidParentTypeException
     * @throws ParentCycleException
     * @throws MissingParentTranslationException
     * @throws ValidationException
     */
    public function assert(?Content $content, ContentType $type, ?Content $parent, array $locales = []): void
    {
        if ($parent === null) {
            if ($type->parent_type_id !== null) {
                throw new InvalidParentTypeException;
            }

            return;
        }

        $parent = Content::withTrashed()->with('type')->find($parent->getKey());

        if ($parent === null) {
            throw ValidationException::withMessages(['parent_id' => __('cms.content.parent_missing')]);
        }

        if ($parent->trashed()) {
            throw ValidationException::withMessages(['parent_id' => __('cms.content.parent_trashed')]);
        }

        if ($content?->exists && ($parent->is($content) || $parent->isDescendantOf($content))) {
            throw new ParentCycleException;
        }

        $this->assertType($type, $parent);
        $this->assertDepth($content, $parent);
        $this->assertTranslations($parent, $locales);
    }

    private function assertType(ContentType $type, Content $parent): void
    {
        $allowed = $type->parent_type_id !== null
            ? $parent->content_type_id === $type->parent_type_id
            : ! $parent->type->is_index;

        if (! $allowed) {
            throw new InvalidParentTypeException;
        }
    }

    private function assertDepth(?Content $content, Content $parent): void
    {
        $max = (int) config('cms.content.max_depth');
        $parentDepth = 1 + $parent->ancestors()->count();

        if ($parentDepth + $this->subtreeHeight($content, $max) > $max) {
            throw ValidationException::withMessages(['parent_id' => __('cms.content.parent_too_deep', ['max' => $max])]);
        }
    }

    /**
     * Levels in the content's own subtree (1 for a leaf or a new content).
     */
    private function subtreeHeight(?Content $content, int $cap): int
    {
        if ($content === null || ! $content->exists) {
            return 1;
        }

        $height = 1;
        $frontier = [$content->getKey()];
        $seen = [$content->getKey() => true];

        while ($height <= $cap) {
            $next = array_values(array_filter(
                Content::withTrashed()->whereIn('parent_id', $frontier)->pluck('id')->all(),
                fn (int $id): bool => ! isset($seen[$id]),
            ));

            if ($next === []) {
                break;
            }

            foreach ($next as $id) {
                $seen[$id] = true;
            }

            $frontier = $next;
            $height++;
        }

        return $height;
    }

    /**
     * @param  list<string>  $locales
     */
    private function assertTranslations(Content $parent, array $locales): void
    {
        foreach ($locales as $locale) {
            if (! ContentTranslation::query()->where('content_id', $parent->getKey())->where('locale', $locale)->exists()) {
                throw new MissingParentTranslationException($locale);
            }
        }
    }
}
