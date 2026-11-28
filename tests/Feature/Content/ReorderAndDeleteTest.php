<?php

declare(strict_types=1);

use App\Actions\Content\DeleteContent;
use App\Actions\Content\DeleteContentTranslation;
use App\Actions\Content\ReorderContents;
use App\Actions\Content\RestoreContent;
use App\Exceptions\ContentHasChildrenException;
use App\Models\Content;
use App\Models\ContentTranslation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->types = contentFixtures();
    $this->actingAs(User::factory()->editor()->create());
});

it('renumbers all siblings 1..n in the given order and ignores foreign ids', function (): void {
    $a = makeContent($this->types['page'], 'a');
    $b = makeContent($this->types['page'], 'b');
    $c = makeContent($this->types['page'], 'c');
    $d = makeContent($this->types['page'], 'd');
    $other = makeContent($this->types['page'], 'other', $a);
    foreach ([$a->id => 3, $b->id => 1, $c->id => 1, $d->id => 0] as $id => $position) {
        Content::query()->whereKey($id)->update(['position' => $position]);
    }

    app(ReorderContents::class)->handle(null, [$c->id, $other->id, $a->id, $b->id, $d->id]);

    expect(Content::query()->roots()->orderBy('position')->pluck('id')->all())->toBe([$c->id, $a->id, $b->id, $d->id])
        ->and(Content::query()->roots()->orderBy('position')->pluck('position')->all())->toBe([1, 2, 3, 4])
        ->and($other->fresh()->parent_id)->toBe($a->id);
});

it('flushes the navigation cache when reordering', function (): void {
    $a = makeContent($this->types['page'], 'a');
    Cache::put('nav.version', 7);

    app(ReorderContents::class)->handle(null, [$a->id]);

    expect(Cache::get('nav.version'))->not->toBe(7);
});

it('blocks deleting content with children and soft deletes a leaf', function (): void {
    $parent = makeContent($this->types['page'], 'parent');
    $leaf = makeContent($this->types['page'], 'leaf', $parent);

    expect(fn () => app(DeleteContent::class)->handle($parent))->toThrow(ContentHasChildrenException::class);
    expect($parent->fresh())->not->toBeNull();

    app(DeleteContent::class)->handle($leaf);
    expect(Content::query()->whereKey($leaf->id)->exists())->toBeFalse()
        ->and(Content::withTrashed()->whereKey($leaf->id)->exists())->toBeTrue();
});

it('restores only while the parent is not trashed', function (): void {
    $parent = makeContent($this->types['page'], 'parent');
    $leaf = makeContent($this->types['page'], 'leaf', $parent);
    app(DeleteContent::class)->handle($leaf);
    app(DeleteContent::class)->handle($parent);

    expect(fn () => app(RestoreContent::class)->handle($leaf->fresh() ?? Content::withTrashed()->findOrFail($leaf->id)))
        ->toThrow(ValidationException::class);

    $parent->restore();
    app(RestoreContent::class)->handle(Content::withTrashed()->findOrFail($leaf->id));
    expect(Content::query()->whereKey($leaf->id)->exists())->toBeTrue();
});

it('requires manage-structure for force delete and blocks it while child rows exist', function (): void {
    $parent = makeContent($this->types['page'], 'parent');
    $leaf = makeContent($this->types['page'], 'leaf', $parent);

    expect(fn () => app(DeleteContent::class)->forceDelete($leaf))->toThrow(AuthorizationException::class);

    $this->actingAs(User::factory()->admin()->create());
    expect(fn () => app(DeleteContent::class)->forceDelete($parent))->toThrow(ContentHasChildrenException::class);

    app(DeleteContent::class)->forceDelete($leaf);
    expect(Content::withTrashed()->whereKey($leaf->id)->exists())->toBeFalse();
});

it('deletes a non-default translation but not the default or one with translated descendants', function (): void {
    $parent = makeContent($this->types['page'], 'parent');
    ContentTranslation::factory()->create(['content_id' => $parent->id, 'locale' => 'fr', 'slug' => 'parent', 'path' => 'parent']);
    $child = makeContent($this->types['page'], 'kid', $parent);
    ContentTranslation::factory()->create(['content_id' => $child->id, 'locale' => 'fr', 'slug' => 'kid', 'path' => 'parent/kid']);

    $fr = fn (Content $c) => $c->translations()->where('locale', 'fr')->firstOrFail();
    $en = fn (Content $c) => $c->translations()->where('locale', 'en')->firstOrFail();

    expect(fn () => app(DeleteContentTranslation::class)->handle($en($parent)))->toThrow(ValidationException::class)
        ->and(fn () => app(DeleteContentTranslation::class)->handle($fr($parent)))->toThrow(ValidationException::class);

    app(DeleteContentTranslation::class)->handle($fr($child));
    app(DeleteContentTranslation::class)->handle($fr($parent));

    expect(ContentTranslation::query()->where('locale', 'fr')->count())->toBe(0);
});
