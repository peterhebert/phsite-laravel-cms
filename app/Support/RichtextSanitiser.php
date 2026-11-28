<?php

declare(strict_types=1);

namespace App\Support;

use Stevebauman\Purify\Facades\Purify;

/**
 * The single place richtext is sanitised on save (spec 03 sections 3.7 and 4.4):
 * the `cms_richtext` Purify profile, then every link is forced to rel="noopener noreferrer".
 */
class RichtextSanitiser
{
    public function clean(string $html): string
    {
        $clean = (string) Purify::config('cms_richtext')->clean($html);

        return (string) preg_replace_callback(
            '/<a\b([^>]*)>/i',
            function (array $match): string {
                $attributes = (string) preg_replace('/\srel\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $match[1]);

                return '<a'.$attributes.' rel="noopener noreferrer">';
            },
            $clean,
        );
    }
}
