<?php

declare(strict_types=1);

use App\Filament\Resources\Languages\LanguageResource;
use App\Filament\Resources\Languages\Pages\CreateLanguage;
use App\Filament\Resources\Languages\Pages\ListLanguages;
use App\Models\ContentTranslation;
use App\Models\Language;
use App\Models\SiteSettings;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->en = Language::factory()->create(['code' => 'en', 'is_default' => true, 'position' => 1]);
    SiteSettings::get();
});

it('forbids editors and allows admins', function (): void {
    $this->actingAs(User::factory()->editor()->create())->get(LanguageResource::getUrl('index'))->assertForbidden();
    $this->actingAs(User::factory()->admin()->create())->get(LanguageResource::getUrl('index'))->assertOk();
});

it('hides navigation from editors', function (): void {
    $this->actingAs(User::factory()->editor()->create());
    expect(LanguageResource::shouldRegisterNavigation())->toBeFalse();

    $this->actingAs(User::factory()->admin()->create());
    expect(LanguageResource::shouldRegisterNavigation())->toBeTrue();
});

it('creates a language from the select', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(CreateLanguage::class)
        ->fillForm(['code' => 'fr'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Language::query()->where('code', 'fr')->first())
        ->is_active->toBeTrue()
        ->is_default->toBeFalse();
});

it('rejects duplicate and unknown codes', function (string $code): void {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(CreateLanguage::class)
        ->fillForm(['code' => $code])
        ->call('create')
        ->assertHasFormErrors(['code']);
})->with(['en', 'zz', 'fra']);

it('lists languages and toggles the default', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $fr = Language::factory()->create(['code' => 'fr', 'position' => 2]);

    Livewire::test(ListLanguages::class)
        ->assertCanSeeTableRecords([$this->en, $fr])
        ->assertTableActionHidden('makeDefault', $this->en)
        ->assertTableActionVisible('makeDefault', $fr)
        ->callTableAction('makeDefault', $fr);

    expect(Language::defaultCode())->toBe('fr');
});

it('shows a notification instead of deleting an in-use language', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $fr = Language::factory()->create(['code' => 'fr', 'position' => 2]);
    ContentTranslation::factory()->create(['locale' => 'fr']);

    Livewire::test(ListLanguages::class)
        ->assertTableActionHidden('delete', $fr)
        ->assertTableActionHidden('delete', $this->en);

    expect(Language::query()->where('code', 'fr')->exists())->toBeTrue();
});

it('deletes an unused language', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $de = Language::factory()->create(['code' => 'de', 'position' => 2]);

    Livewire::test(ListLanguages::class)->callTableAction('delete', $de);

    expect(Language::query()->where('code', 'de')->exists())->toBeFalse();
});
