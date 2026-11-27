<?php

declare(strict_types=1);

use App\Filament\Pages\ManageSiteSettings;
use App\Models\Language;
use App\Models\SiteSettings;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function (): void {
    Language::factory()->create(['code' => 'en', 'is_default' => true, 'position' => 1]);
    Language::factory()->create(['code' => 'fr', 'position' => 2]);
    SiteSettings::get();
});

it('forbids editors and allows admins', function (): void {
    $this->actingAs(User::factory()->editor()->create())->get(ManageSiteSettings::getUrl())->assertForbidden();
    $this->actingAs(User::factory()->admin()->create())->get(ManageSiteSettings::getUrl())->assertOk();
});

it('hides the page from editor navigation', function (): void {
    $this->actingAs(User::factory()->editor()->create());
    expect(ManageSiteSettings::shouldRegisterNavigation())->toBeFalse();
});

it('fills the form with the stored values and presets as a list', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(ManageSiteSettings::class)
        ->assertSchemaStateSet(fn (array $state): bool => $state['theme'] === 'default'
            && collect($state['image_sizes'])->pluck('handle')->values()->all() === ['thumb', 'small', 'medium', 'large']);
});

it('saves valid values and refreshes the cached row', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(ManageSiteSettings::class)
        ->fillForm([
            'title' => ['en' => 'New title', 'fr' => 'Nouveau titre'],
            'timezone' => 'America/Toronto',
            'posts_per_page' => 20,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $fresh = SiteSettings::get();
    expect($fresh->timezone)->toBe('America/Toronto')
        ->and($fresh->posts_per_page)->toBe(20)
        ->and($fresh->getTranslation('title', 'fr'))->toBe('Nouveau titre');
});

it('shows validation errors and leaves the row unchanged', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(ManageSiteSettings::class)
        ->fillForm(['title' => ['en' => 'X'], 'posts_per_page' => 0, 'timezone' => 'Mars/Base'])
        ->call('save')
        ->assertHasFormErrors(['posts_per_page', 'timezone']);

    expect(SiteSettings::query()->first()->posts_per_page)->toBe(10);
});

it('refuses to save for editors', function (): void {
    $this->actingAs(User::factory()->editor()->create());

    Livewire::test(ManageSiteSettings::class)->assertForbidden();
});

it('moves the default language through the form', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(ManageSiteSettings::class)
        ->fillForm(['title' => ['en' => 'X'], 'default_locale' => 'fr'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Language::defaultCode())->toBe('fr');
});
