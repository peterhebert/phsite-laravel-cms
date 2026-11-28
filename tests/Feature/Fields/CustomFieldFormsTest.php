<?php

declare(strict_types=1);

use App\Actions\Users\SaveUser;
use App\Filament\Pages\ManageSiteSettings;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\Field;
use App\Models\Language;
use App\Models\SiteSettings;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function (): void {
    Language::factory()->create(['code' => 'en', 'is_default' => true, 'position' => 1]);
    Language::factory()->create(['code' => 'fr', 'position' => 2]);
    SiteSettings::get()->update(['title' => ['en' => 'Site']]);
    $this->actingAs(User::factory()->admin()->create());
});

it('renders and saves assigned site fields in the settings page', function (): void {
    assignCustomField(Field::factory()->create(['handle' => 'copyright', 'translatable' => true]), 'site', 1, required: true);
    assignCustomField(Field::factory()->create(['handle' => 'phone', 'translatable' => false]), 'site', 1, position: 2);
    SiteSettings::get()->update(['fields' => ['copyright' => ['en' => 'ACME'], 'phone' => '123']]);

    Livewire::test(ManageSiteSettings::class)
        ->assertFormSet(['fields.phone' => '123', 'translatable_fields.en.copyright' => 'ACME'])
        ->fillForm(['fields.phone' => '555', 'translatable_fields.fr.copyright' => 'Tous droits réservés'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(SiteSettings::get()->fields)->toBe([
        'copyright' => ['en' => 'ACME', 'fr' => 'Tous droits réservés'],
        'phone' => '555',
    ]);
});

it('requires the default locale value for a required translatable site field', function (): void {
    assignCustomField(Field::factory()->create(['handle' => 'copyright', 'translatable' => true]), 'site', 1, required: true);

    Livewire::test(ManageSiteSettings::class)
        ->fillForm(['translatable_fields.en.copyright' => ''])
        ->call('save')
        ->assertHasFormErrors(['translatable_fields.en.copyright']);
});

it('does not add a custom fields section when nothing is assigned', function (): void {
    Livewire::test(ManageSiteSettings::class)->assertFormFieldDoesNotExist('fields.copyright');
});

it('renders and saves assigned user fields on create and edit', function (): void {
    assignCustomField(Field::factory()->create(['handle' => 'nickname', 'translatable' => true]), 'user', required: true);

    Livewire::test(CreateUser::class)
        ->fillForm(['name' => 'Ina', 'email' => 'ina@example.com', 'role' => 'editor', 'timezone' => 'UTC'])
        ->call('create')
        ->assertHasFormErrors(['fields.nickname']);

    Livewire::test(CreateUser::class)
        ->fillForm(['name' => 'Ina', 'email' => 'ina@example.com', 'role' => 'editor', 'timezone' => 'UTC', 'fields.nickname' => 'Inny'])
        ->call('create')
        ->assertHasNoFormErrors();

    $user = User::query()->where('email', 'ina@example.com')->firstOrFail();
    expect($user->fields)->toBe(['nickname' => 'Inny']);

    Livewire::test(EditUser::class, ['record' => $user->getKey()])
        ->assertFormSet(['fields.nickname' => 'Inny'])
        ->fillForm(['fields.nickname' => 'Ina'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($user->fresh()->fields)->toBe(['nickname' => 'Ina']);
});

it('drops values of unassigned user fields instead of storing them', function (): void {
    $user = User::factory()->editor()->create(['fields' => ['legacy' => 'kept']]);

    app(SaveUser::class)->handle(auth()->user(), $user, ['fields' => ['legacy' => 'changed', 'other' => 'x']]);

    expect($user->fresh()->fields)->toBe(['legacy' => 'kept']);
});
