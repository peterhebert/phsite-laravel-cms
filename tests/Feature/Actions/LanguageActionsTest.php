<?php

declare(strict_types=1);

use App\Actions\Languages\DeleteLanguage;
use App\Actions\Languages\SaveLanguage;
use App\Actions\Languages\SetDefaultLanguage;
use App\Exceptions\InactiveLanguageException;
use App\Exceptions\LanguageInUseException;
use App\Models\ContentTranslation;
use App\Models\Language;
use App\Models\SiteSettings;
use App\Models\User;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->en = Language::factory()->create(['code' => 'en', 'is_default' => true, 'position' => 1]);
    SiteSettings::get();
});

it('creates a language from a valid intl code', function (): void {
    $fr = app(SaveLanguage::class)->handle(null, ['code' => 'fr']);

    expect($fr->is_active)->toBeTrue()->and($fr->is_default)->toBeFalse()->and($fr->position)->toBe(2);
});

it('makes the very first language the default', function (): void {
    SiteSettings::query()->delete();
    Language::query()->delete();
    Language::flushCache();

    expect(app(SaveLanguage::class)->handle(null, ['code' => 'de'])->is_default)->toBeTrue();
});

it('rejects duplicate, malformed, unknown and reserved codes', function (string $code): void {
    app(SaveLanguage::class)->handle(null, ['code' => $code]);
})->with(['en', 'fra', 'zz', 'E1', ''])->throws(ValidationException::class);

it('rejects codes matching reserved root slugs', function (): void {
    config()->set('cms.reserved_slugs', ['admin', 'fr']);

    app(SaveLanguage::class)->handle(null, ['code' => 'fr']);
})->throws(ValidationException::class);

it('shows intl names', function (): void {
    $fr = Language::factory()->create(['code' => 'fr']);

    expect($this->en->name('en'))->toBe('English')
        ->and($fr->name('en'))->toBe('French')
        ->and($fr->nativeName())->toBe('français');
});

it('moves the default and syncs site settings and caches', function (): void {
    $fr = Language::factory()->create(['code' => 'fr', 'position' => 2]);
    expect(Language::defaultCode())->toBe('en');

    app(SetDefaultLanguage::class)->handle($fr);

    expect(Language::query()->where('is_default', true)->count())->toBe(1)
        ->and(Language::defaultCode())->toBe('fr')
        ->and(SiteSettings::get()->default_locale)->toBe('fr')
        ->and(Language::activeCodes())->toBe(['en', 'fr']);
});

it('refuses an inactive default', function (): void {
    $de = Language::factory()->inactive()->create(['code' => 'de']);

    expect(fn () => app(SetDefaultLanguage::class)->handle($de))->toThrow(InactiveLanguageException::class)
        ->and(Language::defaultCode())->toBe('en');
});

it('protects the default language', function (): void {
    expect(fn () => app(SaveLanguage::class)->handle($this->en, ['is_active' => false]))->toThrow(LanguageInUseException::class)
        ->and(fn () => app(DeleteLanguage::class)->handle($this->en))->toThrow(LanguageInUseException::class);
});

it('protects languages in use', function (): void {
    $fr = Language::factory()->create(['code' => 'fr']);
    ContentTranslation::factory()->create(['locale' => 'fr']);

    expect(fn () => app(SaveLanguage::class)->handle($fr, ['is_active' => false]))->toThrow(LanguageInUseException::class)
        ->and(fn () => app(DeleteLanguage::class)->handle($fr))->toThrow(LanguageInUseException::class);

    $es = Language::factory()->create(['code' => 'es']);
    User::factory()->create(['locale' => 'es']);

    expect($es->isInUse())->toBeTrue();
});

it('deactivates and deletes unused languages and renumbers positions', function (): void {
    $de = Language::factory()->create(['code' => 'de', 'position' => 2]);
    $it = Language::factory()->create(['code' => 'it', 'position' => 3]);

    app(SaveLanguage::class)->handle($de, ['is_active' => false]);
    expect($de->fresh()->is_active)->toBeFalse();

    app(DeleteLanguage::class)->handle($de);

    expect(Language::query()->where('code', 'de')->first())->toBeNull()
        ->and($it->fresh()->position)->toBe(2);
});
