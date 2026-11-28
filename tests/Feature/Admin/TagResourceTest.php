<?php

declare(strict_types=1);

use App\Filament\Resources\Tags\Pages\CreateTag;
use App\Filament\Resources\Tags\Pages\EditTag;
use App\Filament\Resources\Tags\Pages\ListTags;
use App\Filament\Resources\Tags\TagResource;
use App\Models\Content;
use App\Models\Language;
use App\Models\Tag;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function (): void {
    Language::factory()->create(['code' => 'en', 'is_default' => true, 'position' => 1]);
});

it('is accessible to editors and admins', function (): void {
    $this->actingAs(User::factory()->editor()->create())->get(TagResource::getUrl('index'))->assertOk();
    $this->actingAs(User::factory()->admin()->create())->get(TagResource::getUrl('index'))->assertOk();
});

it('creates a tag', function (): void {
    $this->actingAs(User::factory()->editor()->create());

    Livewire::test(CreateTag::class)
        ->fillForm(['slug' => 'php-news', 'name' => ['en' => 'PHP news']])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Tag::query()->where('slug', 'php-news')->firstOrFail()->getTranslation('name', 'en'))->toBe('PHP news');
});

it('rejects duplicate and non alpha_dash slugs', function (): void {
    $this->actingAs(User::factory()->editor()->create());
    Tag::factory()->create(['slug' => 'taken']);

    Livewire::test(CreateTag::class)
        ->fillForm(['slug' => 'taken', 'name' => ['en' => 'X']])
        ->call('create')
        ->assertHasFormErrors(['slug']);

    Livewire::test(CreateTag::class)
        ->fillForm(['slug' => 'bad slug!', 'name' => ['en' => 'X']])
        ->call('create')
        ->assertHasFormErrors(['slug']);
});

it('does not allow changing the slug after creation', function (): void {
    $this->actingAs(User::factory()->editor()->create());
    $tag = Tag::factory()->create(['slug' => 'fixed']);

    Livewire::test(EditTag::class, ['record' => $tag->getRouteKey()])
        ->fillForm(['slug' => 'changed', 'name' => ['en' => 'Renamed']])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($tag->fresh()->slug)->toBe('fixed')->and($tag->fresh()->getTranslation('name', 'en'))->toBe('Renamed');
});

it('deletes a tag and detaches its contents', function (): void {
    $this->actingAs(User::factory()->editor()->create());
    $tag = Tag::factory()->create();
    Content::factory()->create()->tags()->attach($tag);

    Livewire::test(ListTags::class)->assertCanSeeTableRecords([$tag])->callTableAction('delete', $tag);

    expect(Tag::query()->whereKey($tag->id)->exists())->toBeFalse()->and(DB::table('content_tag')->count())->toBe(0);
});
