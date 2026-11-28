<?php

declare(strict_types=1);

use App\Filament\Resources\ContentTypes\ContentTypeResource;
use App\Filament\Resources\ContentTypes\Pages\CreateContentType;
use App\Filament\Resources\ContentTypes\Pages\EditContentType;
use App\Filament\Resources\ContentTypes\Pages\ListContentTypes;
use App\Filament\Support\FieldAssignmentsRelationManager;
use App\Models\Content;
use App\Models\ContentType;
use App\Models\Language;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function (): void {
    Language::factory()->create(['code' => 'en', 'is_default' => true, 'position' => 1]);
});

it('forbids editors and hides the navigation entry', function (): void {
    $this->actingAs(User::factory()->editor()->create());

    $this->get(ContentTypeResource::getUrl('index'))->assertForbidden();
    expect(ContentTypeResource::shouldRegisterNavigation())->toBeFalse();
});

it('lists types for admins', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $type = ContentType::factory()->create();

    Livewire::test(ListContentTypes::class)->assertCanSeeTableRecords([$type]);
});

it('creates a type through the action and nulls the parent for an index type', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $parent = ContentType::factory()->create();

    Livewire::test(CreateContentType::class)
        ->fillForm([
            'handle' => 'news',
            'label' => ['en' => 'News'],
            'template' => 'content.news',
            'is_index' => true,
            'parent_type_id' => $parent->id,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $type = ContentType::query()->where('handle', 'news')->firstOrFail();
    expect($type->is_index)->toBeTrue()->and($type->parent_type_id)->toBeNull();
});

it('validates handle and template on create', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(CreateContentType::class)
        ->fillForm(['handle' => 'Bad', 'label' => ['en' => 'X'], 'template' => 'nope'])
        ->call('create')
        ->assertHasFormErrors(['handle', 'template']);
});

it('keeps the handle immutable on edit', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $type = ContentType::factory()->create(['handle' => 'fixed', 'template' => 'content.fixed']);

    Livewire::test(EditContentType::class, ['record' => $type->getRouteKey()])
        ->fillForm(['handle' => 'changed', 'label' => ['en' => 'Renamed']])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($type->fresh()->handle)->toBe('fixed')
        ->and($type->fresh()->getTranslation('label', 'en'))->toBe('Renamed');
});

it('attaches the field assignments relation manager', function (): void {
    expect(ContentTypeResource::getRelations())->toContain(FieldAssignmentsRelationManager::class);

    $this->actingAs(User::factory()->admin()->create());
    $type = ContentType::factory()->create();

    Livewire::test(EditContentType::class, ['record' => $type->getRouteKey()])->assertSuccessful();
});

it('reports blocked deletions as a notification', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $used = ContentType::factory()->create();
    Content::factory()->create(['content_type_id' => $used->id]);
    $free = ContentType::factory()->create();

    Livewire::test(ListContentTypes::class)->callTableAction('delete', $used);
    expect(ContentType::query()->whereKey($used->id)->exists())->toBeTrue();

    Livewire::test(ListContentTypes::class)->callTableAction('delete', $free);
    expect(ContentType::query()->whereKey($free->id)->exists())->toBeFalse();
});
