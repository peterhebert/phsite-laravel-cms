<?php

declare(strict_types=1);

namespace App\Actions\Content;

use App\Models\ContentTranslation;
use App\Models\Language;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class DeleteContentTranslation
{
    /**
     * Remove one locale. The default locale is mandatory, and a locale cannot go while a descendant still has it
     * (that descendant would lose its ancestor path).
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(ContentTranslation $translation): void
    {
        $content = $translation->content()->withTrashed()->firstOrFail();

        Gate::authorize('update', $content);

        if ($translation->locale === Language::defaultCode()) {
            throw ValidationException::withMessages(['translations' => __('cms.content.cannot_delete_default_translation')]);
        }

        $hasTranslatedDescendants = ContentTranslation::query()
            ->where('locale', $translation->locale)
            ->whereIn('content_id', $content->descendantIds())
            ->exists();

        if ($hasTranslatedDescendants) {
            throw ValidationException::withMessages(['translations' => __('cms.content.translation_has_descendants')]);
        }

        $translation->delete();
    }
}
