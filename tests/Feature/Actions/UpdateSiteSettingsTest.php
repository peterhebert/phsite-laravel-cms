<?php

declare(strict_types=1);

use App\Actions\Settings\UpdateSiteSettings;
use App\Events\ImagePresetsChanged;
use App\Models\Field;
use App\Models\Language;
use App\Models\SiteSettings;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

function validSettings(array $override = []): array
{
    return array_replace([
        'title' => ['en' => 'My Site', 'fr' => 'Mon site'],
        'subtitle' => ['en' => 'Sub'],
        'keywords' => ['en' => 'a, b'],
        'theme' => 'default',
        'timezone' => 'America/Toronto',
        'default_locale' => 'en',
        'posts_per_page' => 20,
        'thumbs_per_page' => 30,
        'image_sizes' => [
            ['handle' => 'thumb', 'mode' => 'crop', 'width' => 120, 'height' => 120],
            ['handle' => 'small', 'mode' => 'scale', 'width' => 255, 'height' => 999],
            ['handle' => 'medium', 'mode' => 'scale', 'width' => 480],
            ['handle' => 'large', 'mode' => 'scale', 'width' => 795],
        ],
    ], $override);
}

beforeEach(function (): void {
    Language::factory()->create(['code' => 'en', 'is_default' => true, 'position' => 1]);
    Language::factory()->create(['code' => 'fr', 'position' => 2]);
    SiteSettings::get();
    Event::fake([ImagePresetsChanged::class]);
});

it('persists values and translations', function (): void {
    $settings = app(UpdateSiteSettings::class)->handle(validSettings());

    $fresh = SiteSettings::get();

    expect($settings->timezone)->toBe('America/Toronto')
        ->and($fresh->posts_per_page)->toBe(20)
        ->and($fresh->getTranslation('title', 'fr'))->toBe('Mon site')
        ->and(SiteSettings::query()->count())->toBe(1);
});

it('normalises the preset list to a keyed object with null scale heights', function (): void {
    app(UpdateSiteSettings::class)->handle(validSettings());

    expect(SiteSettings::get()->image_sizes)->toBe([
        'thumb' => ['mode' => 'crop', 'width' => 120, 'height' => 120],
        'small' => ['mode' => 'scale', 'width' => 255, 'height' => null],
        'medium' => ['mode' => 'scale', 'width' => 480, 'height' => null],
        'large' => ['mode' => 'scale', 'width' => 795, 'height' => null],
    ]);
});

it('dispatches a flush event only when presets change', function (): void {
    app(UpdateSiteSettings::class)->handle(validSettings());
    Event::assertNotDispatched(ImagePresetsChanged::class);

    $sizes = validSettings()['image_sizes'];
    $sizes[3]['width'] = 800;
    app(UpdateSiteSettings::class)->handle(validSettings(['image_sizes' => $sizes]));

    Event::assertDispatchedTimes(ImagePresetsChanged::class, 1);
});

it('accepts additional custom presets', function (): void {
    $sizes = validSettings()['image_sizes'];
    $sizes[] = ['handle' => 'banner', 'mode' => 'crop', 'width' => 1200, 'height' => 300];

    app(UpdateSiteSettings::class)->handle(validSettings(['image_sizes' => $sizes]));

    expect(SiteSettings::get()->image_sizes['banner'])->toBe(['mode' => 'crop', 'width' => 1200, 'height' => 300]);
});

it('rejects invalid input and leaves the row unchanged', function (string $key, mixed $value): void {
    $before = SiteSettings::query()->first()->only(['posts_per_page', 'timezone', 'theme']);

    expect(fn () => app(UpdateSiteSettings::class)->handle(validSettings([$key => $value])))
        ->toThrow(ValidationException::class);

    expect(SiteSettings::query()->first()->only(['posts_per_page', 'timezone', 'theme']))->toBe($before);
})->with([
    'posts_per_page zero' => ['posts_per_page', 0],
    'bad timezone' => ['timezone', 'Mars/Base'],
    'unknown theme' => ['theme', 'nope'],
    'inactive default' => ['default_locale', 'de'],
    'missing default title' => ['title', ['fr' => 'Seulement']],
    'thumb too small' => ['image_sizes', [
        ['handle' => 'thumb', 'mode' => 'crop', 'width' => 5, 'height' => 120],
        ['handle' => 'small', 'mode' => 'scale', 'width' => 255],
        ['handle' => 'medium', 'mode' => 'scale', 'width' => 480],
        ['handle' => 'large', 'mode' => 'scale', 'width' => 795],
    ]],
    'crop without height' => ['image_sizes', [
        ['handle' => 'thumb', 'mode' => 'crop', 'width' => 120],
        ['handle' => 'small', 'mode' => 'scale', 'width' => 255],
        ['handle' => 'medium', 'mode' => 'scale', 'width' => 480],
        ['handle' => 'large', 'mode' => 'scale', 'width' => 795],
    ]],
    'bad mode' => ['image_sizes', [
        ['handle' => 'thumb', 'mode' => 'stretch', 'width' => 120, 'height' => 120],
        ['handle' => 'small', 'mode' => 'scale', 'width' => 255],
        ['handle' => 'medium', 'mode' => 'scale', 'width' => 480],
        ['handle' => 'large', 'mode' => 'scale', 'width' => 795],
    ]],
    'missing large' => ['image_sizes', [
        ['handle' => 'thumb', 'mode' => 'crop', 'width' => 120, 'height' => 120],
        ['handle' => 'small', 'mode' => 'scale', 'width' => 255],
        ['handle' => 'medium', 'mode' => 'scale', 'width' => 480],
        ['handle' => 'extra', 'mode' => 'scale', 'width' => 900],
    ]],
    'duplicate handle' => ['image_sizes', [
        ['handle' => 'thumb', 'mode' => 'crop', 'width' => 120, 'height' => 120],
        ['handle' => 'thumb', 'mode' => 'scale', 'width' => 255],
        ['handle' => 'medium', 'mode' => 'scale', 'width' => 480],
        ['handle' => 'large', 'mode' => 'scale', 'width' => 795],
    ]],
    'bad handle' => ['image_sizes', [
        ['handle' => 'thumb', 'mode' => 'crop', 'width' => 120, 'height' => 120],
        ['handle' => 'Small!', 'mode' => 'scale', 'width' => 255],
        ['handle' => 'medium', 'mode' => 'scale', 'width' => 480],
        ['handle' => 'large', 'mode' => 'scale', 'width' => 795],
    ]],
]);

it('changes the default locale through SetDefaultLanguage', function (): void {
    app(UpdateSiteSettings::class)->handle(validSettings(['default_locale' => 'fr']));

    expect(Language::defaultCode())->toBe('fr')
        ->and(Language::query()->where('is_default', true)->count())->toBe(1);
});

it('validates and merges custom fields and keeps orphans', function (): void {
    assignCustomField(Field::factory()->create(['handle' => 'copyright', 'translatable' => false]), 'site', 1);
    $settings = SiteSettings::get();
    $settings->fields = ['orphan' => 'keep', 'copyright' => 'old'];
    $settings->save();

    app(UpdateSiteSettings::class)->handle(validSettings(['fields' => ['copyright' => 'new', 'unassigned' => 'dropped']]));

    expect(SiteSettings::get()->fields)->toBe(['orphan' => 'keep', 'copyright' => 'new']);
});

it('stores translatable custom fields per locale and rolls back on invalid values', function (): void {
    assignCustomField(Field::factory()->create(['handle' => 'tagline', 'translatable' => true]), 'site', 1, required: true);

    app(UpdateSiteSettings::class)->handle(validSettings(['translatable_fields' => ['en' => ['tagline' => 'Hi'], 'fr' => ['tagline' => 'Salut']]]));
    expect(SiteSettings::get()->fields)->toBe(['tagline' => ['en' => 'Hi', 'fr' => 'Salut']]);

    expect(fn () => app(UpdateSiteSettings::class)->handle(validSettings(['title' => ['en' => 'Changed'], 'translatable_fields' => ['en' => ['tagline' => '']]])))
        ->toThrow(ValidationException::class);
    expect(SiteSettings::get()->getTranslation('title', 'en'))->not->toBe('Changed');
});

it('reads imagePresets and fields with locale fallback', function (): void {
    $settings = SiteSettings::get();
    $settings->fields = ['tagline' => ['en' => 'Hello']];
    $settings->save();

    expect(SiteSettings::get()->imagePresets()['thumb'])->toBe(['mode' => 'crop', 'width' => 120, 'height' => 120])
        ->and(SiteSettings::get()->field('tagline', 'fr'))->toBe('Hello');
});
