<?php

declare(strict_types=1);

use App\Filament\Pages\SiteFieldAssignments;
use App\Filament\Pages\UserFieldAssignments;
use App\Filament\Resources\OptionLists\Pages\ListOptionLists;
use App\Filament\Support\FieldAssignmentsRelationManager;
use App\Models\ContentType;
use App\Models\Field;
use App\Models\FieldAssignment;
use App\Models\Language;
use App\Models\MediaType;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function (): void {
    Language::factory()->create(['code' => 'en', 'is_default' => true, 'position' => 1]);
    $this->actingAs(User::factory()->admin()->create());
});

it('assigns a field on the user page and offers only unassigned fields', function (): void {
    $assigned = Field::factory()->create(['handle' => 'already']);
    $free = Field::factory()->create(['handle' => 'free']);
    FieldAssignment::factory()->forOwner('user')->create(['field_id' => $assigned->id, 'position' => 1]);

    Livewire::test(UserFieldAssignments::class)
        ->assertCanSeeTableRecords(FieldAssignment::query()->get())
        ->callTableAction('assign', data: ['field_id' => $free->id, 'required' => true])
        ->assertHasNoTableActionErrors();

    $row = FieldAssignment::query()->where('field_id', $free->id)->firstOrFail();

    expect($row)->owner_type->toBe('user')->owner_id->toBeNull()->required->toBeTrue()->position->toBe(2);
});

it('assigns to the site with owner id 1', function (): void {
    $field = Field::factory()->create();

    Livewire::test(SiteFieldAssignments::class)
        ->callTableAction('assign', data: ['field_id' => $field->id, 'required' => false]);

    expect(FieldAssignment::query()->first())->owner_type->toBe('site')->owner_id->toBe(1);
});

it('only lists the owner\'s assignments', function (): void {
    $mine = FieldAssignment::factory()->forOwner('site', 1)->create();
    $other = FieldAssignment::factory()->forOwner('user')->create();

    Livewire::test(SiteFieldAssignments::class)
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$other]);
});

it('toggles required and removes an assignment', function (): void {
    $a = FieldAssignment::factory()->forOwner('user')->create(['position' => 1]);
    $b = FieldAssignment::factory()->forOwner('user')->create(['position' => 2]);

    Livewire::test(UserFieldAssignments::class)
        ->callTableAction('remove', $a);

    expect(FieldAssignment::query()->whereKey($a->id)->exists())->toBeFalse()
        ->and($b->fresh()->position)->toBe(1);

    Livewire::test(UserFieldAssignments::class)
        ->call('updateTableColumnState', 'required', (string) $b->id, true);

    expect($b->fresh()->required)->toBeTrue();
});

it('reorders through the action and ignores foreign ids', function (): void {
    $a = FieldAssignment::factory()->forOwner('user')->create(['position' => 1]);
    $b = FieldAssignment::factory()->forOwner('user')->create(['position' => 2]);
    $foreign = FieldAssignment::factory()->forOwner('site', 1)->create(['position' => 9]);

    Livewire::test(UserFieldAssignments::class)
        ->call('reorderTable', [$b->id, $a->id, $foreign->id]);

    expect([$b->fresh()->position, $a->fresh()->position, $foreign->fresh()->position])->toBe([1, 2, 9]);
});

it('provides a reusable relation manager for content and media types', function (): void {
    $type = ContentType::factory()->create();
    $mediaType = MediaType::factory()->create();
    $field = Field::factory()->create();

    foreach ([$type, $mediaType] as $owner) {
        Livewire::test(FieldAssignmentsRelationManager::class, ['ownerRecord' => $owner, 'pageClass' => ListOptionLists::class])
            ->callTableAction('assign', data: ['field_id' => $field->id, 'required' => true]);

        expect(FieldAssignment::query()->where('owner_type', $owner->getMorphClass())->where('owner_id', $owner->getKey())->first())
            ->required->toBeTrue()->position->toBe(1);
    }
});
