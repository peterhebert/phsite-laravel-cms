<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Language;
use App\Models\SiteSettings;
use Illuminate\Database\Seeder;

class SiteSettingsSeeder extends Seeder
{
    /**
     * Seed the single settings row. Never overwrites an existing (possibly edited) row.
     */
    public function run(): void
    {
        $locale = Language::query()->default()->value('code') ?? (string) config('app.locale');

        SiteSettings::query()->firstOrCreate(['id' => 1], [
            'theme' => 'default',
            'timezone' => 'UTC',
            'default_locale' => $locale,
            'posts_per_page' => 10,
            'thumbs_per_page' => 30,
            'image_sizes' => SiteSettings::defaultImageSizes(),
            'title' => [$locale => (string) config('app.name')],
        ]);
    }
}
