<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\ContentType;
use App\Models\SiteSettings;
use Illuminate\Database\Seeder;

class ContentTypeSeeder extends Seeder
{
    /**
     * Seed the four content types (idempotent on `handle`, existing rows untouched)
     * and point `site_settings.default_content_type_id` at `static_page` when unset.
     */
    public function run(): void
    {
        $definitions = [
            'static_page' => ['Static page', ['children_in_menu' => true, 'show_on_home' => false, 'in_feed' => false, 'has_blocks' => true]],
            'blog' => ['Blog', ['is_index' => true, 'children_in_menu' => false, 'show_on_home' => false, 'in_feed' => false]],
            'gallery' => ['Gallery', ['is_index' => true, 'children_in_menu' => false, 'show_on_home' => false, 'in_feed' => false]],
        ];

        foreach ($definitions as $handle => [$label, $flags]) {
            $this->seedType($handle, $label, $flags);
        }

        $blog = ContentType::query()->where('handle', 'blog')->firstOrFail();

        $this->seedType('blog_entry', 'Blog entry', [
            'parent_type_id' => $blog->id,
            'show_on_home' => true,
            'in_feed' => true,
            'children_in_menu' => false,
        ]);

        $settings = SiteSettings::query()->find(1);
        if ($settings !== null && $settings->default_content_type_id === null) {
            $settings->update([
                'default_content_type_id' => ContentType::query()->where('handle', 'static_page')->value('id'),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $flags
     */
    private function seedType(string $handle, string $label, array $flags): void
    {
        ContentType::query()->firstOrCreate(['handle' => $handle], [
            'label' => ['en' => $label],
            'template' => 'content.'.$handle,
            ...$flags,
        ]);
    }
}
