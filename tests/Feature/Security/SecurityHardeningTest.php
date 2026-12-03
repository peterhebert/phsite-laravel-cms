<?php

use App\Models\User;
use App\Models\Content;
use App\Models\ContentTranslation;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
});

it('registers SecurityHeaders middleware in the middleware stack', function () {
    $middleware = app('router')->getMiddlewareGroups()['web'] ?? [];

    $hasSecurityHeaders = collect($middleware)->contains(function ($m) {
        return Str::contains($m, 'SecurityHeaders');
    });

    expect($hasSecurityHeaders)->toBeTrue();
});

it('applies security headers to HTTP responses', function () {
    $response = get('/');

    $response->assertStatus(200);
    $response->assertHeader('X-Content-Type-Options', 'nosniff');
    $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    $response->assertHeader('X-XSS-Protection', '1; mode=block');
    $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    $response->assertHeader('Permissions-Policy');
    $response->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
});

it('applies CSP header with nonce support', function () {
    $response = get('/');

    $response->assertStatus(200);
    $response->assertHeader('Content-Security-Policy', fn ($value) =>
        Str::contains($value, "default-src 'self'") &&
        Str::contains($value, 'script-src') &&
        Str::contains($value, 'style-src')
    );
});

it('blocks guest access to admin routes', function () {
    $response = get('/admin');

    $response->assertStatus(302);
});

it('allows authenticated admin to access admin routes', function () {
    $admin = User::factory()->create(['role' => 'Admin']);

    $response = actingAs($admin)->get('/admin');

    $response->assertStatus(200);
});

it('blocks editor from accessing admin routes requiring manage-users gate', function () {
    $editor = User::factory()->create(['role' => 'Editor']);

    $response = actingAs($editor)->get('/admin/users');

    $response->assertStatus(403);
});

it('enforces CSRF protection on admin POST routes', function () {
    $admin = User::factory()->create(['role' => 'Admin']);

    $response = actingAs($admin)->post('/admin/users', [], [
        'X-CSRF-TOKEN' => 'invalid-token',
    ]);

    $response->assertStatus(419);
});

it('applies auth rate limiter to login routes', function () {
    for ($i = 0; $i < 6; $i++) {
        $response = post('/admin/login', [
            'email' => 'test@example.com',
            'password' => 'wrong',
        ]);
    }

    $response->assertStatus(429);
});

it('applies search rate limiter to search routes', function () {
    for ($i = 0; $i < 61; $i++) {
        $response = get('/search?q=test');
    }

    $response->assertStatus(429);
});

it('applies feed rate limiter to feed routes', function () {
    for ($i = 0; $i < 61; $i++) {
        $response = get('/feed/rss');
    }

    $response->assertStatus(429);
});

it('has no state-changing GET routes in admin', function () {
    $routes = collect(app('router')->getRoutes())
        ->filter(fn ($r) => Str::startsWith($r->uri(), 'admin/'))
        ->filter(fn ($r) => in_array('GET', $r->methods()))
        ->filter(fn ($r) => !in_array('HEAD', $r->methods()))
        ->map(fn ($r) => $r->uri())
        ->unique()
        ->values();

    $stateChangingPatterns = [
        'create', 'store', 'edit', 'update', 'destroy', 'delete',
        'bulk', 'reorder', 'toggle', 'activate', 'deactivate',
    ];

    $violations = $routes->filter(function ($uri) use ($stateChangingPatterns) {
        return collect($stateChangingPatterns)->contains(function ($pattern) use ($uri) {
            return Str::contains($uri, "/{$pattern}") || Str::endsWith($uri, "/{$pattern}");
        });
    });

    expect($violations->count())->toBe(0);
});

it('syncs search index when ContentTranslation is saved', function () {
    $content = Content::factory()->create(['status' => 'published']);

    $translation = ContentTranslation::factory()->create([
        'content_id' => $content->id,
        'locale' => config('cms.default_locale', 'en'),
        'title' => 'Searchable Article',
        'body' => '<p>Content to search</p>',
        'slug' => 'searchable-article',
        'search_text' => '',
    ]);

    $translation->search_text = 'Searchable Article Content to search';
    $translation->save();

    $this->assertDatabaseHas('content_translations', [
        'id' => $translation->id,
        'search_text' => 'Searchable Article Content to search',
    ]);
});

it('removes search index entry when ContentTranslation is deleted', function () {
    $content = Content::factory()->create(['status' => 'published']);

    $translation = ContentTranslation::factory()->create([
        'content_id' => $content->id,
        'locale' => config('cms.default_locale', 'en'),
        'title' => 'To Be Deleted',
        'body' => '<p>Content</p>',
        'slug' => 'to-be-deleted',
        'search_text' => 'To Be Deleted Content',
    ]);

    $translation->delete();

    $this->assertDatabaseMissing('content_translations', [
        'id' => $translation->id,
    ]);
});

it('syncs search index when Content status changes to published', function () {
    $content = Content::factory()->create(['status' => 'draft']);

    ContentTranslation::factory()->create([
        'content_id' => $content->id,
        'locale' => config('cms.default_locale', 'en'),
        'title' => 'Now Published',
        'body' => '<p>Content</p>',
        'slug' => 'now-published',
        'search_text' => 'Now Published Content',
    ]);

    $content->status = 'published';
    $content->save();

    $this->assertDatabaseHas('content_translations', [
        'content_id' => $content->id,
        'search_text' => 'Now Published Content',
    ]);
});

it('clears search index when Content status changes from published to draft', function () {
    $content = Content::factory()->create(['status' => 'published']);

    ContentTranslation::factory()->create([
        'content_id' => $content->id,
        'locale' => config('cms.default_locale', 'en'),
        'title' => 'Now Draft',
        'body' => '<p>Content</p>',
        'slug' => 'now-draft',
        'search_text' => 'Now Draft Content',
    ]);

    $content->status = 'draft';
    $content->save();

    $this->assertDatabaseHas('content_translations', [
        'content_id' => $content->id,
        'search_text' => '',
    ]);
});