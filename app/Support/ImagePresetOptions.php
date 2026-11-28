<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\SiteSettings;

/**
 * `handle => label` for every configured image preset plus `original` (spec 05 section 3.5).
 */
class ImagePresetOptions
{
    /**
     * @return array<string, string>
     */
    public static function all(): array
    {
        $options = [];

        foreach (SiteSettings::get()->imagePresets() as $handle => $preset) {
            $options[$handle] = $preset['mode'] === 'crop'
                ? "{$handle} — crop {$preset['width']}×{$preset['height']}"
                : "{$handle} — scale {$preset['width']}";
        }

        return $options + ['original' => __('cms.blocks.original_size')];
    }
}
