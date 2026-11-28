<?php

declare(strict_types=1);

use App\Actions\Tags\DeleteTag;
use App\Actions\Tags\SyncContentTags;
use App\Models\Content;
use App\Models\Language;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    Language::factory()->create(['code' => 'en', 'is_default' => true, 'position' => 1]);
    $this->actingAs(User::factory()->editor()->create());
});

it('syncs existing ids and creates tags from new slugs', function (): void {
    $existing = Tag::factory()->create(['slug' => 'php']);
    $stale = Tag::factory()->create(['slug' => 'old']);
    $content = Content::factory()->create();
    $content->tags()->attach($stale);

    app(SyncContentTags::class)->handle($content, [$existing->id, 'laravel']);

    expect($content->tags()->pluck('slug')->sort()->values()->all())->toBe(['laravel', 'php'])
        ->and(Tag::query()->where('slug', 'laravel')->firstOrFail()->getTranslation('name', 'en'))->toBe('laravel');
});

it('does not duplicate a tag when the slug already exists', function (): void {
    Tag::factory()->create(['slug' => 'php']);
    $content = Content::factory()->create();

    app(SyncContentTags::class)->handle($content, ['php', 'php']);

    expect(Tag::query()->where('slug', 'php')->count())->toBe(1)->and($content->tags()->count())->toBe(1);
});

it('rejects invalid new slugs', function (): void {
    $content = Content::factory()->create();

    expect(fn () => app(SyncContentTags::class)->handle($content, ['Bad Slug']))
        ->toThrow(ValidationException::class);
});

it('detaches contents and returns how many were affected when deleting a tag', function (): void {
    $tag = Tag::factory()->create();
    Content::factory()->count(2)->create()->each(fn (Content $c) => $c->tags()->attach($tag));

    $affected = app(DeleteTag::class)->handle($tag);

    expect($affected)->toBe(2)
        ->and(Tag::query()->whereKey($tag->id)->exists())->toBeFalse()
        ->and(DB::table('content_tag')->count())->toBe(0);
});
