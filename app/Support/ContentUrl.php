<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\ContentTranslation;
use App\Models\Language;
use App\Models\SiteSettings;

/**
 * The only public URL builder (spec 04 section 2.3). The default locale is unprefixed.
 */
final class ContentUrl
{
    public static function path(string $locale, string $path): string
    {
        $path = trim($path, '/');

        if ($locale === Language::defaultCode()) {
            return '/'.$path;
        }

        return $path === '' ? '/'.$locale : '/'.$locale.'/'.$path;
    }

    public static function forTranslation(ContentTranslation $translation): string
    {
        if (SiteSettings::get()->home_content_id === $translation->content_id) {
            return self::path($translation->locale, '');
        }

        return self::path($translation->locale, $translation->path);
    }
}
