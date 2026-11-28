<?php

declare(strict_types=1);

use App\Actions\Content\SaveContent;
use App\Exceptions\ReservedSlugException;
use App\Models\ContentRedirect;
use App\Models\ContentTranslation;
use App\Models\SiteSettings;
use App\Models\User;
use App\Support\ContentUrl;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->types = contentFixtures();
    $this->actor = User::factory()->editor()->create();
    $this->actingAs($this->actor);
});

it('creates content with a generated slug, path, draft status, position and author', function (): void {
    makeContent($this->types['page'], 'first')->update(['position' => 4]);

    $content = savePage(['en' => ['title' => 'About us']]);
    $translation = $content->translations()->firstOrFail();

    expect($translation->slug)->toBe('about-us')
        ->and($translation->path)->toBe('about-us')
        ->and($translation->status->value)->toBe('draft')
        ->and($content->position)->toBe(5)
        ->and($content->user_id)->toBe($this->actor->id);
});

it('requires a default-locale translation on create', function (): void {
    expect(fn () => savePage(['fr' => ['title' => 'À propos']]))->toThrow(ValidationException::class);
});

it('transliterates slugs and suffixes sibling collisions', function (): void {
    $first = savePage(['en' => ['title' => 'Crème brûlée']]);
    $second = savePage(['en' => ['title' => 'Crème brûlée']]);
    $third = savePage(['en' => ['title' => 'Crème brûlée']]);
    $parent = savePage(['en' => ['title' => 'Docs']]);
    $child = savePage(['en' => ['title' => 'Crème brûlée']], $parent->id);

    expect($first->translations()->value('slug'))->toBe('creme-brulee')
        ->and($second->translations()->value('slug'))->toBe('creme-brulee-2')
        ->and($third->translations()->value('slug'))->toBe('creme-brulee-3')
        ->and($child->translations()->value('path'))->toBe('docs/creme-brulee');
});

it('rejects an empty generated slug and colliding typed slugs', function (): void {
    expect(fn () => savePage(['en' => ['title' => '!!!']]))->toThrow(ValidationException::class);

    savePage(['en' => ['title' => 'Taken', 'slug' => 'taken']]);

    expect(fn () => savePage(['en' => ['title' => 'Other', 'slug' => 'taken']]))->toThrow(ValidationException::class);
});

it('forbids reserved, suffix, view and language slugs', function (string $slug, string $exception): void {
    expect(fn () => savePage(['en' => ['title' => 'X', 'slug' => $slug]]))->toThrow($exception);
})->with([
    ['p2', ValidationException::class],
    ['view', ValidationException::class],
    ['fr', ValidationException::class],
    ['en', ValidationException::class],
    ['Admin', ValidationException::class],
    ['a b', ValidationException::class],
    ['admin', ReservedSlugException::class],
    ['search', ReservedSlugException::class],
    ['feed', ReservedSlugException::class],
    ['media', ReservedSlugException::class],
    ['tag', ReservedSlugException::class],
]);

it('allows reserved words below the root but never suffix or language words', function (): void {
    $docs = savePage(['en' => ['title' => 'Docs']]);

    $admin = savePage(['en' => ['title' => 'Admin', 'slug' => 'admin']], $docs->id);

    expect($admin->translations()->value('path'))->toBe('docs/admin');
    expect(fn () => savePage(['en' => ['title' => 'P', 'slug' => 'p2']], $docs->id))->toThrow(ValidationException::class)
        ->and(fn () => savePage(['en' => ['title' => 'P', 'slug' => 'fr']], $docs->id))->toThrow(ValidationException::class);
});

it('keeps the same path in two locales and the slug when only the title changes', function (): void {
    $content = savePage(['en' => ['title' => 'About', 'slug' => 'about'], 'fr' => ['title' => 'À propos', 'slug' => 'about']]);

    expect(ContentTranslation::query()->where('path', 'about')->count())->toBe(2);

    app(SaveContent::class)->handle($this->actor, $content, ['translations' => ['en' => ['title' => 'About us now']]]);

    expect($content->translations()->where('locale', 'en')->value('slug'))->toBe('about')
        ->and(ContentRedirect::query()->count())->toBe(0);
});

it('builds urls per locale and for the home content', function (): void {
    $home = makeContent($this->types['page'], 'welcome');
    ContentTranslation::factory()->published()->create(['content_id' => $home->id, 'locale' => 'fr', 'slug' => 'bienvenue', 'path' => 'bienvenue']);
    SiteSettings::get()->update(['home_content_id' => $home->id]);

    expect(ContentUrl::path('en', 'about'))->toBe('/about')
        ->and(ContentUrl::path('fr', 'about'))->toBe('/fr/about')
        ->and(ContentUrl::forTranslation($home->translations()->where('locale', 'en')->firstOrFail()))->toBe('/')
        ->and(ContentUrl::forTranslation($home->translations()->where('locale', 'fr')->firstOrFail()))->toBe('/fr');
});
