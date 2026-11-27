<?php

declare(strict_types=1);

use App\Enums\PublicationState;
use App\Models\ContentTranslation;
use App\Models\SiteSettings;
use App\Models\Tag;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoContentSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    config()->set('cms.admin', ['name' => 'Root', 'email' => 'root@example.com', 'password' => 'secret-pass']);
});

it('runs the demo seeder in the testing environment', function (): void {
    $this->seed(DatabaseSeeder::class);

    expect(ContentTranslation::query()->where('locale', 'en')->where('path', 'blog')->exists())->toBeTrue();
});

it('seeds the demo structure the end to end suite needs', function (): void {
    $this->seed(DatabaseSeeder::class);

    $find = fn (string $path, string $locale = 'en'): ContentTranslation => ContentTranslation::query()
        ->where('locale', $locale)->where('path', $path)->firstOrFail();

    $home = $find('home');
    $settings = SiteSettings::query()->first();

    expect($settings->home_content_id)->toBe($home->content_id)
        ->and($settings->webmaster_id)->not->toBeNull()
        ->and($settings->editor_id)->not->toBeNull()
        ->and($find('about/team')->content->parent_id)->toBe($find('about')->content_id)
        ->and($find('blog')->content->type->handle)->toBe('blog')
        ->and($find('gallery')->content->type->handle)->toBe('gallery')
        ->and($find('blog/scheduled-entry')->publicationState())->toBe(PublicationState::Scheduled)
        ->and($find('blog/expired-entry')->publicationState())->toBe(PublicationState::Expired)
        ->and($find('blog/first-entry')->publicationState())->toBe(PublicationState::Live)
        ->and($find('blog/bilingual-entry', 'fr')->publicationState())->toBe(PublicationState::Draft)
        ->and($find('blog/bilingual-entry')->publicationState())->toBe(PublicationState::Live);
});

it('seeds the demo tag, an image and a content-blocks page', function (): void {
    $this->seed(DatabaseSeeder::class);

    $tag = Tag::query()->where('slug', 'demo')->firstOrFail();
    $entry = ContentTranslation::query()->where('locale', 'en')->where('path', 'blog/first-entry')->firstOrFail()->content;
    $blocks = ContentTranslation::query()->where('locale', 'en')->where('path', 'blocks-demo')->firstOrFail();

    expect($tag->contents)->toHaveCount(2)
        ->and($entry->media)->toHaveCount(1)
        ->and(json_encode($blocks->content_blocks))->toContain('Lorem demonstrationem')
        ->and($blocks->content->type->has_blocks)->toBeTrue();
});

it('is idempotent on (locale, path)', function (): void {
    $this->seed(DatabaseSeeder::class);
    $counts = [
        DB::table('contents')->count(), DB::table('content_translations')->count(),
        DB::table('tags')->count(), DB::table('content_tag')->count(),
        DB::table('media')->count(), DB::table('content_media')->count(), DB::table('users')->count(),
    ];

    $this->seed(DemoContentSeeder::class);
    $this->seed(DemoContentSeeder::class);

    expect([
        DB::table('contents')->count(), DB::table('content_translations')->count(),
        DB::table('tags')->count(), DB::table('content_tag')->count(),
        DB::table('media')->count(), DB::table('content_media')->count(), DB::table('users')->count(),
    ])->toBe($counts);
});
