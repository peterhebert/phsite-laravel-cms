<?php

declare(strict_types=1);

use App\Actions\Content\RebuildContentPaths;
use App\Actions\Content\SaveContent;
use App\Actions\Content\SaveContentTranslation;
use App\Exceptions\MissingParentTranslationException;
use App\Models\ContentRedirect;
use App\Models\ContentTranslation;
use App\Models\User;

beforeEach(function (): void {
    $this->types = contentFixtures();
    $this->actor = User::factory()->editor()->create();
    $this->actingAs($this->actor);
});

it('rewrites descendants and writes redirects when a slug changes, only in that locale', function (): void {
    $root = savePage(['en' => ['title' => 'Development', 'slug' => 'development'], 'fr' => ['title' => 'Dév', 'slug' => 'dev']]);
    $mid = savePage(['en' => ['title' => 'Mid', 'slug' => 'mid'], 'fr' => ['title' => 'Mid', 'slug' => 'mid']], $root->id);
    $leaf = savePage(['en' => ['title' => 'Leaf', 'slug' => 'leaf']], $mid->id);

    app(SaveContent::class)->handle($this->actor, $root, ['translations' => ['en' => ['title' => 'Docs', 'slug' => 'docs']]]);

    expect($root->translations()->where('locale', 'en')->value('path'))->toBe('docs')
        ->and($mid->translations()->where('locale', 'en')->value('path'))->toBe('docs/mid')
        ->and($leaf->translations()->where('locale', 'en')->value('path'))->toBe('docs/mid/leaf')
        ->and($mid->translations()->where('locale', 'fr')->value('path'))->toBe('dev/mid');

    expect(ContentRedirect::query()->where('locale', 'en')->orderBy('from_path')->pluck('from_path')->all())
        ->toBe(['development', 'development/mid', 'development/mid/leaf'])
        ->and(ContentRedirect::query()->where('locale', 'fr')->count())->toBe(0);
});

it('moves a page with its descendants in every locale and keeps one redirect row per old path', function (): void {
    $a = savePage(['en' => ['slug' => 'a', 'title' => 'A'], 'fr' => ['slug' => 'a', 'title' => 'A']]);
    $b = savePage(['en' => ['slug' => 'b', 'title' => 'B'], 'fr' => ['slug' => 'b', 'title' => 'B']]);
    $child = savePage(['en' => ['slug' => 'kid', 'title' => 'Kid'], 'fr' => ['slug' => 'kid', 'title' => 'Kid']], $a->id);
    $grandchild = savePage(['en' => ['slug' => 'g', 'title' => 'G']], $child->id);

    app(SaveContent::class)->handle($this->actor, $child, ['parent_id' => $b->id]);
    app(SaveContent::class)->handle($this->actor, $child, ['parent_id' => $a->id]);
    app(SaveContent::class)->handle($this->actor, $child, ['parent_id' => $b->id]);

    expect($child->translations()->where('locale', 'en')->value('path'))->toBe('b/kid')
        ->and($child->translations()->where('locale', 'fr')->value('path'))->toBe('b/kid')
        ->and($grandchild->translations()->where('locale', 'en')->value('path'))->toBe('b/kid/g');

    expect(ContentRedirect::query()->where('locale', 'en')->where('from_path', 'a/kid')->count())->toBe(1)
        ->and(ContentRedirect::query()->where('from_path', 'b/kid')->count())->toBe(0);
});

it('refuses a move when the new parent lacks a translation the page has', function (): void {
    $a = savePage(['en' => ['slug' => 'a', 'title' => 'A'], 'fr' => ['slug' => 'a', 'title' => 'A']]);
    $enOnly = savePage(['en' => ['slug' => 'only', 'title' => 'Only']]);
    $child = savePage(['en' => ['slug' => 'kid', 'title' => 'Kid'], 'fr' => ['slug' => 'kid', 'title' => 'Kid']], $a->id);

    expect(fn () => app(SaveContent::class)->handle($this->actor, $child, ['parent_id' => $enOnly->id]))
        ->toThrow(MissingParentTranslationException::class, 'fr');

    expect($child->fresh()->parent_id)->toBe($a->id)
        ->and($child->translations()->where('locale', 'en')->value('path'))->toBe('a/kid');
});

it('rebuilds atomically', function (): void {
    $root = savePage(['en' => ['slug' => 'development', 'title' => 'Development']]);
    $mid = savePage(['en' => ['slug' => 'mid', 'title' => 'Mid']], $root->id);
    savePage(['en' => ['slug' => 'leaf', 'title' => 'Leaf']], $mid->id);

    $root->translations()->where('locale', 'en')->update(['slug' => 'docs']);
    $armed = true;
    $updates = 0;
    ContentTranslation::updating(function () use (&$updates, &$armed): void {
        if ($armed && ++$updates === 2) {
            throw new RuntimeException('boom');
        }
    });

    expect(fn () => app(RebuildContentPaths::class)->handle($root))->toThrow(RuntimeException::class);
    $armed = false;

    expect(ContentTranslation::query()->orderBy('id')->pluck('path')->all())->toBe(['development', 'development/mid', 'development/mid/leaf'])
        ->and(ContentRedirect::query()->count())->toBe(0);
});

it('previews the number of rewritten paths without writing', function (): void {
    $root = savePage(['en' => ['slug' => 'development', 'title' => 'Development']]);
    savePage(['en' => ['slug' => 'mid', 'title' => 'Mid']], $root->id);
    $root->translations()->where('locale', 'en')->update(['slug' => 'docs']);

    expect(app(RebuildContentPaths::class)->preview($root))->toBe(2)
        ->and(ContentTranslation::query()->where('path', 'like', 'docs%')->count())->toBe(0)
        ->and(ContentRedirect::query()->count())->toBe(0)
        ->and(app(RebuildContentPaths::class)->handle($root))->toBe(2);
});

it('deletes the redirect when renaming back to an old path', function (): void {
    $content = savePage(['en' => ['slug' => 'old', 'title' => 'Old']]);

    app(SaveContent::class)->handle($this->actor, $content, ['translations' => ['en' => ['slug' => 'new']]]);
    expect(ContentRedirect::query()->where('from_path', 'old')->count())->toBe(1);

    app(SaveContent::class)->handle($this->actor, $content, ['translations' => ['en' => ['slug' => 'old']]]);
    expect(ContentRedirect::query()->where('from_path', 'old')->count())->toBe(0)
        ->and(ContentRedirect::query()->where('from_path', 'new')->count())->toBe(1);
});

it('rejects a child translation when the parent has none in that locale and creates no row', function (): void {
    $parent = makeContent($this->types['page'], 'parent');
    $child = makeContent($this->types['page'], 'child', $parent);

    expect(fn () => app(SaveContentTranslation::class)->handle($child, 'fr', ['title' => 'Enfant']))
        ->toThrow(MissingParentTranslationException::class);

    expect(ContentTranslation::query()->where('locale', 'fr')->count())->toBe(0);
});
