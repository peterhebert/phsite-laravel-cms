<?php

declare(strict_types=1);

use App\Actions\Fields\SaveCustomFieldValues;
use App\Models\Field;
use App\Models\Language;
use App\Models\Media;
use App\Models\MediaTranslation;
use App\Models\MediaType;
use App\Models\SiteSettings;
use App\Models\User;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    Language::factory()->create(['code' => 'en', 'is_default' => true, 'position' => 1]);
    Language::factory()->create(['code' => 'fr', 'position' => 2]);
});

it('stores site values as handle.locale and requires the default locale only', function (): void {
    assignCustomField(Field::factory()->create(['handle' => 'copyright', 'translatable' => true]), 'site', 1, required: true);
    $site = SiteSettings::get();
    $action = app(SaveCustomFieldValues::class);

    $action->handle($site, [], ['en' => ['copyright' => 'ACME']]);
    expect(SiteSettings::get()->fields)->toBe(['copyright' => ['en' => 'ACME']]);

    $action->handle(SiteSettings::get(), [], ['en' => ['copyright' => 'ACME'], 'fr' => ['copyright' => '']]);
    expect(SiteSettings::get()->fields)->toBe(['copyright' => ['en' => 'ACME']]);

    expect(fn () => $action->handle(SiteSettings::get(), [], ['fr' => ['copyright' => 'Salut']]))
        ->toThrow(ValidationException::class);
});

it('stores neutral site values flat', function (): void {
    assignCustomField(Field::factory()->create(['handle' => 'phone', 'translatable' => false]), 'site', 1);

    app(SaveCustomFieldValues::class)->handle(SiteSettings::get(), ['phone' => '123']);

    expect(SiteSettings::get()->fields)->toBe(['phone' => '123']);
});

it('splits media across media.fields and media_translations.fields', function (): void {
    $type = MediaType::factory()->create();
    assignCustomField(Field::factory()->create(['handle' => 'credit', 'translatable' => false]), $type);
    assignCustomField(Field::factory()->create(['handle' => 'caption', 'translatable' => true]), $type, position: 2);
    $media = Media::factory()->create(['media_type_id' => $type->id]);
    $row = MediaTranslation::factory()->for($media)->create(['locale' => 'en']);

    app(SaveCustomFieldValues::class)->handle($media, ['credit' => 'Jo'], ['en' => ['caption' => 'A cat']]);

    expect($media->fresh()->fields)->toBe(['credit' => 'Jo'])->and($row->fresh()->fields)->toBe(['caption' => 'A cat']);
});

it('stores user values flat regardless of translatable', function (): void {
    assignCustomField(Field::factory()->create(['handle' => 'nickname', 'translatable' => true]), 'user');
    $user = User::factory()->create();

    app(SaveCustomFieldValues::class)->handle($user, ['nickname' => 'Bob']);

    expect($user->fresh()->fields)->toBe(['nickname' => 'Bob']);
});

it('sanitises richtext values on save but leaves text untouched', function (): void {
    assignCustomField(Field::factory()->richtext()->create(['handle' => 'body', 'translatable' => false]), 'user');
    assignCustomField(Field::factory()->create(['handle' => 'plain', 'translatable' => false]), 'user', position: 2);
    $user = User::factory()->create();

    app(SaveCustomFieldValues::class)->handle($user, [
        'body' => '<p>Hi</p><script>alert(1)</script><a href="javascript:alert(1)" onclick="x()">x</a><a href="https://example.com">ok</a><img src=x onerror=alert(1)>',
        'plain' => '<b>x</b>',
    ]);

    $fields = $user->fresh()->fields;

    expect($fields['body'])->toContain('<p>Hi</p>')->toContain('rel="noopener noreferrer"')->toContain('https://example.com')
        ->not->toContain('<script')->not->toContain('javascript:')->not->toContain('onclick')->not->toContain('onerror')
        ->and($fields['plain'])->toBe('<b>x</b>');
});
