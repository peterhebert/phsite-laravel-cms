<?php

declare(strict_types=1);

use App\Filament\Pages\SiteFieldAssignments;
use App\Filament\Pages\UserFieldAssignments;
use App\Filament\Resources\Fields\FieldResource;
use App\Filament\Resources\Fields\Pages\CreateField;
use App\Filament\Resources\Fields\Pages\EditField;
use App\Filament\Resources\Fields\Pages\ListFields;
use App\Filament\Resources\OptionLists\OptionListResource;
use App\Models\Field;
use App\Models\FieldAssignment;
use App\Models\Language;
use App\Models\OptionList;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function (): void {
    Language::factory()->create(['code' => 'en', 'is_default' => true, 'position' => 1]);
    Language::factory()->create(['code' => 'fr', 'position' => 2]);
});

it('forbids editors on every structure screen and allows admins', function (): void {
    $urls = [
        FieldResource::getUrl('index'),
        OptionListResource::getUrl('index'),
        SiteFieldAssignments::getUrl(),
        UserFieldAssignments::getUrl(),
    ];

    $this->actingAs(User::factory()->editor()->create());
    foreach ($urls as $url) {
        $this->get($url)->assertForbidden();
    }
    expect(FieldResource::shouldRegisterNavigation())->toBeFalse()
        ->and(SiteFieldAssignments::shouldRegisterNavigation())->toBeFalse()
        ->and(UserFieldAssignments::shouldRegisterNavigation())->toBeFalse();

    $this->actingAs(User::factory()->admin()->create());
    foreach ($urls as $url) {
        $this->get($url)->assertOk();
    }
    expect(FieldResource::shouldRegisterNavigation())->toBeTrue();
});

it('creates a translated field and lists it with zero assignments', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(CreateField::class)
        ->fillForm([
            'handle' => 'subtitle_alt',
            'type' => 'text',
            'label' => ['en' => 'Alt subtitle', 'fr' => 'Sous-titre'],
            'translatable' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $field = Field::query()->where('handle', 'subtitle_alt')->firstOrFail();

    expect($field->getTranslation('label', 'fr'))->toBe('Sous-titre');

    Livewire::test(ListFields::class)
        ->assertCanSeeTableRecords([$field])
        ->assertTableColumnStateSet('assignments_count', 0, $field);
});

it('rejects invalid handles', function (string $handle): void {
    $this->actingAs(User::factory()->admin()->create());
    Field::factory()->create(['handle' => 'taken']);

    Livewire::test(CreateField::class)
        ->fillForm(['handle' => $handle, 'type' => 'text', 'label' => ['en' => 'X']])
        ->call('create')
        ->assertHasFormErrors(['handle']);

    expect(Field::query()->count())->toBe(1);
})->with(['Body', '1abc', 'my-field', 'title', 'fr', 'taken']);

it('keeps the handle immutable on edit', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $field = Field::factory()->create(['handle' => 'original']);

    Livewire::test(EditField::class, ['record' => $field->getRouteKey()])
        ->assertFormFieldDisabled('handle')
        ->set('data.handle', 'changed')
        ->call('save')
        ->assertHasNoFormErrors();

    expect($field->fresh()->handle)->toBe('original');
});

it('disables locked attributes when assigned and updates label and rules', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $field = Field::factory()->create(['translatable' => true]);
    FieldAssignment::factory()->create(['field_id' => $field->id]);

    Livewire::test(EditField::class, ['record' => $field->getRouteKey()])
        ->assertFormFieldDisabled('type')
        ->assertFormFieldDisabled('translatable')
        ->fillForm(['label' => ['en' => 'Renamed'], 'rules' => ['max' => 10]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($field->fresh())->translatable->toBeTrue()->rules->toBe(['max' => 10])
        ->and($field->fresh()->getTranslation('label', 'en'))->toBe('Renamed');
});

it('requires an option list for list fields', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(CreateField::class)
        ->fillForm(['handle' => 'choice', 'type' => 'list', 'label' => ['en' => 'Choice']])
        ->call('create')
        ->assertHasFormErrors(['option_list_id' => 'required']);

    $list = OptionList::factory()->create();

    Livewire::test(CreateField::class)
        ->fillForm(['handle' => 'choice', 'type' => 'list', 'multiple' => true, 'option_list_id' => $list->id, 'label' => ['en' => 'Choice']])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Field::query()->where('handle', 'choice')->first())->multiple->toBeTrue();
});

it('rejects inconsistent rules and stores null when empty', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(CreateField::class)
        ->fillForm(['handle' => 'a', 'type' => 'text', 'label' => ['en' => 'A'], 'rules' => ['exact' => 3, 'min' => 1]])
        ->call('create')
        ->assertHasFormErrors();

    Livewire::test(CreateField::class)
        ->fillForm(['handle' => 'b', 'type' => 'text', 'label' => ['en' => 'B'], 'rules' => ['min' => 5, 'max' => 2]])
        ->call('create')
        ->assertHasFormErrors();

    Livewire::test(CreateField::class)
        ->fillForm(['handle' => 'c', 'type' => 'text', 'label' => ['en' => 'C']])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Field::query()->where('handle', 'c')->first()->rules)->toBeNull();
});

it('blocks deleting an assigned field from the table', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $assigned = Field::factory()->create();
    FieldAssignment::factory()->create(['field_id' => $assigned->id]);
    $free = Field::factory()->create();

    Livewire::test(ListFields::class)->callTableAction('delete', $assigned);
    expect(Field::query()->whereKey($assigned->id)->exists())->toBeTrue();

    Livewire::test(ListFields::class)->callTableAction('delete', $free);
    expect(Field::query()->whereKey($free->id)->exists())->toBeFalse();
});
