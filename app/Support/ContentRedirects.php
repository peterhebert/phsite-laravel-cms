<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\ContentRedirect;

/**
 * Redirect rows reference the content, never another path, so chains cannot exist (spec 04 section 3.7).
 */
class ContentRedirects
{
    public function record(string $locale, string $fromPath, int $contentId): void
    {
        ContentRedirect::query()->updateOrCreate(
            ['locale' => $locale, 'from_path' => $fromPath],
            ['content_id' => $contentId],
        );
    }

    /**
     * A redirect never shadows a live path: drop rows whose `from_path` is now a real path.
     */
    public function forgetLive(string $locale, string $path): void
    {
        ContentRedirect::query()->where('locale', $locale)->where('from_path', $path)->delete();
    }
}
