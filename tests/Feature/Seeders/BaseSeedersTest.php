<?php

declare(strict_types=1);

use App\Models\ContentType;
use App\Models\Field;
use App\Models\Language;
use App\Models\SiteSettings;
use Database\Seeders\ContentTypeSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\FieldSeeder;
use Database\Seeders\LanguageSeeder;
use Database\Seeders\MediaTypeSeeder;
use Database\Seeders\OptionListSeeder;
use Database\Seeders\SiteSettingsSeeder;
use Illuminate\Support\Facades\DB;

/**
 * @return array<string, int>
 */
function tableCounts(): array
{
    $counts = [];
    foreach (['languages', 'site_settings', 'content_types', 'media_types', 'option_lists', 'option_list_items', 'fields', 'field_assignments', 'users', 'contents', 'content_translations', 'tags', 'content_tag', 'media', 'content_media'] as $table) {
        $counts[$table] = DB::table($table)->count();
    }

    return $counts;
}

beforeEach(function (): void {
    config()->set('cms.admin', ['name' => 'Root', 'email' => 'root@example.com', 'password' => 'secret-pass']);
});

it('seeds the base structure', function (): void {
    $this->seed(DatabaseSeeder::class);

    $english = Language::query()->where('code', 'en')->first();
    $settings = SiteSettings::query()->first();

    expect($english->is_default)->toBeTrue()
        ->and($english->is_active)->toBeTrue()
        ->and(Language::query()->default()->count())->toBe(1)
        ->and(SiteSettings::query()->count())->toBe(1)
        ->and($settings->default_locale)->toBe('en')
        ->and($settings->theme)->toBe('default')
        ->and($settings->posts_per_page)->toBe(10)
        ->and($settings->thumbs_per_page)->toBe(30)
        ->and($settings->image_sizes)->toBe(SiteSettings::defaultImageSizes())
        ->and($settings->defaultContentType->handle)->toBe('static_page')
        ->and(ContentType::query()->count())->toBe(4)
        ->and(DB::table('media_types')->pluck('handle')->sort()->values()->all())->toBe(['application', 'audio', 'image', 'text', 'video'])
        ->and(DB::table('option_lists')->where('handle', 'link_style')->exists())->toBeTrue()
        ->and(Field::query()->count())->toBe(3);
});

it('seeds content types with the specified flags', function (): void {
    $this->seed([LanguageSeeder::class, SiteSettingsSeeder::class, ContentTypeSeeder::class]);

    $types = ContentType::query()->get()->keyBy('handle');

    expect($types['static_page']->has_blocks)->toBeTrue()
        ->and($types['static_page']->children_in_menu)->toBeTrue()
        ->and($types['static_page']->show_on_home)->toBeFalse()
        ->and($types['static_page']->in_feed)->toBeFalse()
        ->and($types['blog_entry']->parentType->handle)->toBe('blog')
        ->and($types['blog_entry']->show_on_home)->toBeTrue()
        ->and($types['blog_entry']->in_feed)->toBeTrue()
        ->and($types['blog_entry']->children_in_menu)->toBeFalse()
        ->and($types['blog_entry']->has_blocks)->toBeFalse()
        ->and($types['blog']->is_index)->toBeTrue()
        ->and($types['gallery']->is_index)->toBeTrue()
        ->and($types['gallery']->in_feed)->toBeFalse()
        ->and($types['gallery']->template)->toBe('content.gallery');
});

it('assigns the seeded fields to the right owners', function (): void {
    $this->seed([LanguageSeeder::class, SiteSettingsSeeder::class, ContentTypeSeeder::class, MediaTypeSeeder::class, OptionListSeeder::class, FieldSeeder::class]);

    $body = Field::query()->where('handle', 'body')->first();
    $copyright = Field::query()->where('handle', 'copyright')->first();

    expect($body->type->value)->toBe('richtext')
        ->and($body->translatable)->toBeTrue()
        ->and($body->assignments()->where('owner_type', 'content_type')->count())->toBe(4)
        ->and(Field::query()->where('handle', 'description')->first()->assignments()->count())->toBe(4)
        ->and($copyright->assignments()->count())->toBe(1);

    $siteAssignment = $copyright->assignments()->first();

    expect($siteAssignment->owner_type)->toBe('site')
        ->and($siteAssignment->owner_id)->toBe(1)
        ->and($siteAssignment->required)->toBeTrue();
});

it('is idempotent and never overwrites edited values', function (): void {
    $this->seed(DatabaseSeeder::class);
    $before = tableCounts();
    $ids = ContentType::query()->orderBy('id')->pluck('id')->all();

    SiteSettings::query()->first()->update(['posts_per_page' => 25, 'image_sizes' => ['thumb' => ['mode' => 'crop', 'width' => 99, 'height' => 99]]]);
    Field::query()->where('handle', 'body')->first()->setTranslation('label', 'en', 'Edited label')->save();

    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(tableCounts())->toBe($before)
        ->and(ContentType::query()->orderBy('id')->pluck('id')->all())->toBe($ids)
        ->and(SiteSettings::query()->first()->posts_per_page)->toBe(25)
        ->and(SiteSettings::query()->first()->image_sizes['thumb']['width'])->toBe(99)
        ->and(Field::query()->where('handle', 'body')->first()->getTranslation('label', 'en'))->toBe('Edited label');
});
