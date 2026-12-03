<?php

use App\Models\Content;
use App\Models\ContentTranslation;
use App\Models\Media;

use function Pest\Laravel\get;
use function Pest\Laravel\assertRedirect;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();

    $this->seed();
});

it('serves a valid RSS feed at /feed/rss', function () {
    $content = Content::factory()->create(['status' => 'published']);

    ContentTranslation::factory()->create([
        'content_id' => $content->id,
        'locale' => config('cms.default_locale', 'en'),
        'title' => 'Published Article',
        'body' => '<p>Hello world</p>',
        'slug' => 'published-article',
        'excerpt' => 'An excerpt',
        'search_text' => 'Published Article excerpt',
    ]);

    $response = get('/feed/rss');

    $response->assertStatus(200);
    $response->assertHeader('Content-Type', fn ($value) => Str::startsWith($value, 'application/rss+xml'));
    $response->assertSee('<rss');
    $response->assertSee('Published Article');
    $response->assertSee('<item');
});

it('serves a valid Atom feed at /feed/atom', function () {
    $content = Content::factory()->create(['status' => 'published']);

    ContentTranslation::factory()->create([
        'content_id' => $content->id,
        'locale' => config('cms.default_locale', 'en'),
        'title' => 'Published Article',
        'body' => '<p>Hello world</p>',
        'slug' => 'published-article',
        'excerpt' => 'An excerpt',
        'search_text' => 'Published Article excerpt',
    ]);

    $response = get('/feed/atom');

    $response->assertStatus(200);
    $response->assertHeader('Content-Type', fn ($value) => Str::startsWith($value, 'application/atom+xml'));
    $response->assertSee('<feed');
    $response->assertSee('Published Article');
});

it('returns 404 for RSS feed with an inactive locale', function () {
    $response = get('/feed/rss/zz');

    $response->assertStatus(404);
});

it('returns 404 for Atom feed with an inactive locale', function () {
    $response = get('/feed/atom/zz');

    $response->assertStatus(404);
});

it('301 redirects self link when locale is present in path for RSS', function () {
    $content = Content::factory()->create(['status' => 'published']);

    ContentTranslation::factory()->create([
        'content_id' => $content->id,
        'locale' => config('cms.default_locale', 'en'),
        'title' => 'Published Article',
        'body' => '<p>Hello world</p>',
        'slug' => 'published-article',
    ]);

    $response = get('/feed/rss/en');

    $response->assertStatus(301);
    assertRedirect('/feed/rss');
});

it('301 redirects self link when locale is present in path for Atom', function () {
    $content = Content::factory()->create(['status' => 'published']);

    ContentTranslation::factory()->create([
        'content_id' => $content->id,
        'locale' => config('cms.default_locale', 'en'),
        'title' => 'Published Article',
        'body' => '<p>Hello world</p>',
        'slug' => 'published-article',
    ]);

    $response = get('/feed/atom/en');

    $response->assertStatus(301);
    assertRedirect('/feed/atom');
});

it('omits unpublished content from RSS feed', function () {
    Content::factory()->create(['status' => 'published']);

    $draft = Content::factory()->create(['status' => 'draft']);

    ContentTranslation::factory()->create([
        'content_id' => $draft->id,
        'locale' => config('cms.default_locale', 'en'),
        'title' => 'Draft Article',
        'body' => '<p>Draft</p>',
        'slug' => 'draft-article',
    ]);

    $response = get('/feed/rss');

    $response->assertStatus(200);
    $response->assertDontSee('Draft Article');
});

it('includes media enclosure in RSS feed when content has attachments', function () {
    $content = Content::factory()->create(['status' => 'published']);

    $media = Media::factory()->create([
        'disk' => 'local',
        'path' => 'uploads/article-image.jpg',
        'mime_type' => 'image/jpeg',
        'size' => 12345,
        'url' => 'https://example.test/uploads/article-image.jpg',
    ]);

    $content->attachments()->attach($media->id, ['caption' => 'Article image']);

    ContentTranslation::factory()->create([
        'content_id' => $content->id,
        'locale' => config('cms.default_locale', 'en'),
        'title' => 'Article with Media',
        'body' => '<p>Hello world</p>',
        'slug' => 'article-with-media',
    ]);

    $response = get('/feed/rss');

    $response->assertStatus(200);
    $response->assertSee('<enclosure');
});

it('includes media enclosure in Atom feed when content has attachments', function () {
    $content = Content::factory()->create(['status' => 'published']);

    $media = Media::factory()->create([
        'disk' => 'local',
        'path' => 'uploads/article-image.jpg',
        'mime_type' => 'image/jpeg',
        'size' => 12345,
        'url' => 'https://example.test/uploads/article-image.jpg',
    ]);

    $content->attachments()->attach($media->id, ['caption' => 'Article image']);

    ContentTranslation::factory()->create([
        'content_id' => $content->id,
        'locale' => config('cms.default_locale', 'en'),
        'title' => 'Article with Media',
        'body' => '<p>Hello world</p>',
        'slug' => 'article-with-media',
    ]);

    $response = get('/feed/atom');

    $response->assertStatus(200);
    $response->assertSee('rel="enclosure"');
});

it('sanitizes XML control characters from feed content', function () {
    $content = Content::factory()->create(['status' => 'published']);

    ContentTranslation::factory()->create([
        'content_id' => $content->id,
        'locale' => config('cms.default_locale', 'en'),
        'title' => 'Clean Title',
        'body' => "<p>Hello\x00World</p>",
        'slug' => 'clean-title',
    ]);

    $response = get('/feed/rss');

    $response->assertStatus(200);
    $response->assertDontSee("\x00");
});

it('escapes CDATA close sequence in feed content', function () {
    $content = Content::factory()->create(['status' => 'published']);

    ContentTranslation::factory()->create([
        'content_id' => $content->id,
        'locale' => config('cms.default_locale', 'en'),
        'title' => 'CDATA Test',
        'body' => '<p>Something]]>here</p>',
        'slug' => 'cdata-test',
    ]);

    $response = get('/feed/rss');

    $response->assertStatus(200);
    $response->assertSee(']]&gt;');
});

it('sets cache control header on feed responses', function () {
    $content = Content::factory()->create(['status' => 'published']);

    ContentTranslation::factory()->create([
        'content_id' => $content->id,
        'locale' => config('cms.default_locale', 'en'),
        'title' => 'Cached Article',
        'body' => '<p>Hello world</p>',
        'slug' => 'cached-article',
    ]);

    $response = get('/feed/rss');

    $response->assertStatus(200);
    $response->assertHeader('Cache-Control', fn ($value) => Str::contains($value, 'public') && Str::contains($value, 'max-age'));
});

it('returns 304 when feed is unchanged and client sends matching ETag', function () {
    $content = Content::factory()->create(['status' => 'published']);

    ContentTranslation::factory()->create([
        'content_id' => $content->id,
        'locale' => config('cms.default_locale', 'en'),
        'title' => 'ETag Article',
        'body' => '<p>Hello world</p>',
        'slug' => 'etag-article',
    ]);

    $first = get('/feed/rss');
    $etag = $first->headers->get('ETag');

    $second = get('/feed/rss', [
        'If-None-Match' => $etag,
    ]);

    $second->assertStatus(304);
});

it('applies feed item limit from cms config', function () {
    $limit = config('cms.feed.item_limit', 10);

    foreach (range(1, $limit + 5) as $i) {
        $content = Content::factory()->create(['status' => 'published']);

        ContentTranslation::factory()->create([
            'content_id' => $content->id,
            'locale' => config('cms.default_locale', 'en'),
            'title' => "Article $i",
            'body' => "<p>Body $i</p>",
            'slug' => "article-$i",
        ]);
    }

    $response = get('/feed/rss');

    $response->assertStatus(200);
    preg_match_all('/<item[^>]*>/', $response->getContent(), $items);
    expect(count($items[0]))->toBeLessThanOrEqual($limit);
});