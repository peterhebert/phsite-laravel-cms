<?php

declare(strict_types=1);

use App\Filament\Resources\OptionLists\OptionListResource;
use App\Filament\Resources\OptionLists\Pages\CreateOptionList;
use App\Filament\Resources\OptionLists\Pages\EditOptionList;
use App\Filament\Resources\OptionLists\Pages\ListOptionLists;
use App\Models\Field;
use App\Models\Language;
use App\Models\OptionList;
use App\Models\OptionListItem;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function (): void {
    Language::factory()->create(['code' => 'en', 'is_default' => true, 'position' => 1]);
});

it('forbids editors and allows admins', function (): void {
    $this->actingAs(User::factory()->editor()->create())->get(OptionListResource::getUrl('index'))->assertForbidden();
    $this->actingAs(User::factory()->admin()->create())->get(OptionListResource::getUrl('index'))->assertOk();
});

it('hides navigation from editors', function (): void {
    $this->actingAs(User::factory()->editor()->create());
    expect(OptionListResource::shouldRegisterNavigation())->toBeFalse();
});

it('creates a list with items in repeater order', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(CreateOptionList::class)
        ->fillForm([
            'handle' => 'link_style',
            'label' => ['en' => 'Link style'],
            'items' => [
                ['value' => 'b', 'label' => ['en' => 'B']],
                ['value' => 'a', 'label' => ['en' => 'A']],
                ['value' => 'c', 'label' => ['en' => 'C']],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $list = OptionList::query()->where('handle', 'link_style')->firstOrFail();

    expect($list->items->pluck('value')->all())->toBe(['b', 'a', 'c'])
        ->and($list->items->pluck('position')->all())->toBe([1, 2, 3]);
});

it('validates the handle and item values', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(CreateOptionList::class)
        ->fillForm([
            'handle' => 'Bad Handle',
            'label' => ['en' => 'X'],
            'items' => [['value' => 'a b', 'label' => ['en' => 'A']]],
        ])
        ->call('create')
        ->assertHasFormErrors(['handle', 'items.0.value']);
});

it('loads, edits and keeps the handle immutable', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $list = OptionList::factory()->create(['handle' => 'sizes']);
    OptionListItem::factory()->create(['option_list_id' => $list->id, 'value' => 's', 'position' => 1]);

    Livewire::test(EditOptionList::class, ['record' => $list->getRouteKey()])
        ->assertFormSet(['handle' => 'sizes', 'label' => ['en' => $list->getTranslation('label', 'en')]])
        ->fillForm(['handle' => 'changed', 'label' => ['en' => 'Sizes']])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($list->fresh())->handle->toBe('sizes')
        ->and($list->fresh()->getTranslation('label', 'en'))->toBe('Sizes')
        ->and($list->items()->count())->toBe(1);
});

it('blocks deleting a list in use and deletes an unused one', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $used = OptionList::factory()->create();
    Field::factory()->create(['option_list_id' => $used->id]);
    $free = OptionList::factory()->create();

    Livewire::test(ListOptionLists::class)
        ->assertCanSeeTableRecords([$used, $free])
        ->callTableAction('delete', $used);

    expect(OptionList::query()->whereKey($used->id)->exists())->toBeTrue();

    Livewire::test(ListOptionLists::class)->callTableAction('delete', $free);

    expect(OptionList::query()->whereKey($free->id)->exists())->toBeFalse();
});
