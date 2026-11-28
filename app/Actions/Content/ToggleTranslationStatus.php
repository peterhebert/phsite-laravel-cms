<?php

declare(strict_types=1);

namespace App\Actions\Content;

use App\Enums\PublishStatus;
use App\Models\Content;
use App\Models\ContentTranslation;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

class ToggleTranslationStatus
{
    /**
     * Publish or unpublish one translation. Publishing stamps `published_at` only when it is empty,
     * so a scheduled date is never overwritten.
     *
     * @throws AuthorizationException
     */
    public function handle(ContentTranslation $translation, PublishStatus $status, ?CarbonInterface $publishedAt = null): ContentTranslation
    {
        Gate::authorize('update', $translation->content()->withTrashed()->firstOrFail());

        $values = ['status' => $status];

        if ($status === PublishStatus::Published && ($publishedAt !== null || $translation->published_at === null)) {
            $values['published_at'] = $publishedAt ?? now();
        }

        $translation->update($values);

        return $translation;
    }

    /**
     * Bulk variant used by the admin table: rows without a translation in `$locale` are reported, never skipped silently.
     *
     * @param  iterable<Content>  $contents
     * @return array{changed: int, missing: list<int>}
     */
    public function forLocale(iterable $contents, string $locale, PublishStatus $status): array
    {
        $changed = 0;
        $missing = [];

        foreach ($contents as $content) {
            $translation = $content->translations()->where('locale', $locale)->first();

            if ($translation === null) {
                $missing[] = $content->id;

                continue;
            }

            $this->handle($translation, $status);
            $changed++;
        }

        return ['changed' => $changed, 'missing' => $missing];
    }
}
