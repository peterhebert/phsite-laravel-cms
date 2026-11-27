<?php

declare(strict_types=1);

use App\Models\Content;
use App\Models\ContentTranslation;
use App\Models\ContentType;
use App\Models\Language;
use App\Models\Media;
use App\Models\MediaTranslation;
use App\Models\MediaType;
use App\Models\SiteSettings;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

it('returns children and media ordered by position', function (): void {
    $parent = Content::factory()->create();
    $second = Content::factory()->create(['parent_id' => $parent->id, 'position' => 2]);
    $first = Content::factory()->create(['parent_id' => $parent->id, 'position' => 1]);
    $mediaB = Media::factory()->create();
    $mediaA = Media::factory()->create();
    $parent->media()->attach([$mediaB->id => ['position' => 2], $mediaA->id => ['position' => 1]]);

    expect($parent->children->pluck('id')->all())->toBe([$first->id, $second->id])
        ->and($parent->media->pluck('id')->all())->toBe([$mediaA->id, $mediaB->id])
        ->and($first->parent->id)->toBe($parent->id);
});

it('selects a content translation by locale', function (): void {
    Language::factory()->create(['code' => 'en']);
    Language::factory()->create(['code' => 'fr']);
    $content = Content::factory()->create();
    ContentTranslation::factory()->for($content)->create(['locale' => 'en', 'title' => 'Hello']);
    ContentTranslation::factory()->for($content)->create(['locale' => 'fr', 'title' => 'Bonjour']);

    expect($content->translation('fr')->first()->title)->toBe('Bonjour')
        ->and($content->translation()->first()->title)->toBe('Hello')
        ->and($content->translations)->toHaveCount(2);
});

it('attaches tags to content and exposes translatable names', function (): void {
    $content = Content::factory()->create();
    $tag = Tag::factory()->create(['slug' => 'travel', 'name' => ['en' => 'Travel', 'fr' => 'Voyage']]);
    $content->tags()->attach($tag);

    expect($content->tags->first()->slug)->toBe('travel')
        ->and($tag->getTranslation('name', 'fr'))->toBe('Voyage')
        ->and($tag->getRouteKeyName())->toBe('slug')
        ->and($tag->contents)->toHaveCount(1);
});

it('keeps content type relations and flags', function (): void {
    $blog = ContentType::factory()->create(['handle' => 'blog', 'is_index' => true]);
    $entry = ContentType::factory()->create(['handle' => 'blog_entry', 'parent_type_id' => $blog->id, 'has_blocks' => true]);

    expect($entry->parentType->id)->toBe($blog->id)
        ->and($blog->childTypes->pluck('id')->all())->toBe([$entry->id])
        ->and($entry->has_blocks)->toBeTrue()
        ->and($blog->has_blocks)->toBeFalse();
});

it('keeps media relations and exposes focal points as floats', function (): void {
    $type = MediaType::factory()->create(['handle' => 'image']);
    $uploader = User::factory()->create();
    $english = Language::factory()->create(['code' => 'en']);
    $media = Media::factory()->create(['media_type_id' => $type->id, 'uploaded_by' => $uploader->id])->fresh();
    MediaTranslation::factory()->for($media)->create(['locale' => $english->code]);

    expect($media->type->id)->toBe($type->id)
        ->and($media->uploader->id)->toBe($uploader->id)
        ->and($media->translations)->toHaveCount(1)
        ->and($media->focal_x)->toBe(0.5)
        ->and($media->focal_y)->toBe(0.5)
        ->and($type->media)->toHaveCount(1);

    $media->update(['focal_x' => 0.3333]);

    expect($media->fresh()->focal_x)->toBe(0.333);
});

it('returns the single cached site settings row and flushes on save', function (): void {
    Language::factory()->create(['code' => 'en', 'is_default' => true]);

    $settings = SiteSettings::get();

    DB::enableQueryLog();
    $again = SiteSettings::get();
    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    expect(SiteSettings::query()->count())->toBe(1)
        ->and($again->id)->toBe($settings->id)
        ->and($queries)->toBeEmpty()
        ->and(Cache::has('site_settings'))->toBeTrue()
        ->and($settings->image_sizes['thumb'])->toBe(['mode' => 'crop', 'width' => 120, 'height' => 120]);

    $settings->update(['posts_per_page' => 25]);

    expect(Cache::has('site_settings'))->toBeFalse()
        ->and(SiteSettings::get()->posts_per_page)->toBe(25);
});

it('exposes site settings relations and translatable title', function (): void {
    Language::factory()->create(['code' => 'en', 'is_default' => true]);
    $admin = User::factory()->admin()->create();
    $type = ContentType::factory()->create();
    $home = Content::factory()->create();

    $settings = SiteSettings::get();
    $settings->forceFill([
        'webmaster_id' => $admin->id, 'editor_id' => $admin->id,
        'default_content_type_id' => $type->id, 'home_content_id' => $home->id,
    ])->setTranslation('title', 'en', 'My site')->save();

    $settings = $settings->fresh();

    expect($settings->webmaster->is($admin))->toBeTrue()
        ->and($settings->editor->is($admin))->toBeTrue()
        ->and($settings->defaultContentType->is($type))->toBeTrue()
        ->and($settings->homeContent->is($home))->toBeTrue()
        ->and($settings->title)->toBe('My site');
});
