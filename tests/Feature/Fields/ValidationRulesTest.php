<?php

declare(strict_types=1);

use App\Enums\FieldType;
use App\Models\Language;
use App\Models\Media;
use App\Rules\CharacterLength;
use App\Rules\EmailList;
use App\Rules\FieldRulesDefinition;
use App\Rules\MediaDirectory;
use App\Rules\MediaPath;
use App\Rules\ReservedFieldHandle;
use App\Rules\SafeLink;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

beforeEach(function (): void {
    Language::factory()->create(['code' => 'en', 'is_default' => true, 'position' => 1]);
});

it('rejects reserved handles and locale codes', function (string $handle, bool $ok): void {
    Language::factory()->create(['code' => 'fr', 'position' => 2]);

    expect(Validator::make(['h' => $handle], ['h' => [new ReservedFieldHandle]])->passes())->toBe($ok);
})->with([['title', false], ['TITLE', false], ['fr', false], ['subtitle_alt', true]]);

it('checks character length', function (): void {
    $rule = fn (mixed $v, ?int $min, ?int $max, ?int $exact) => Validator::make(
        ['v' => $v],
        ['v' => [new CharacterLength($min, $max, $exact)]],
    )->passes();

    expect($rule('ab', 3, null, null))->toBeFalse()
        ->and($rule('éé', null, 2, null))->toBeTrue()
        ->and($rule('éé', null, null, 3))->toBeFalse()
        ->and($rule('éé', null, null, 2))->toBeTrue();
});

it('checks email lists', function (): void {
    $check = fn (string $v) => Validator::make(['v' => $v], ['v' => [new EmailList]])->passes();

    expect($check('a@b.co,c@d.org'))->toBeTrue()
        ->and($check('a@b.co,x'))->toBeFalse();
});

it('checks media paths', function (): void {
    Storage::fake('media');
    Storage::disk('media')->put('docs/a.txt', 'x');

    $file = fn (string $v) => Validator::make(['v' => $v], ['v' => [new MediaPath(false)]])->passes();
    $dir = fn (string $v) => Validator::make(['v' => $v], ['v' => [new MediaPath(true)]])->passes();

    expect($file('docs/a.txt'))->toBeTrue()
        ->and($file('docs/missing.txt'))->toBeFalse()
        ->and($file('../etc/passwd'))->toBeFalse()
        ->and($file('/docs/a.txt'))->toBeFalse()
        ->and($dir('docs'))->toBeTrue()
        ->and($dir('nope'))->toBeFalse();
});

it('checks media directories', function (): void {
    Media::factory()->create(['directory' => 'uploads']);
    $check = fn (mixed $v) => Validator::make(['v' => $v], ['v' => ['nullable', new MediaDirectory]])->passes();

    expect($check(null))->toBeTrue()
        ->and($check(''))->toBeTrue()
        ->and($check('uploads'))->toBeTrue()
        ->and($check('uploads/../x'))->toBeFalse()
        ->and($check('other'))->toBeFalse();
});

it('checks safe links', function (string $url, bool $ok): void {
    expect(Validator::make(['v' => $url], ['v' => [new SafeLink]])->passes())->toBe($ok);
})->with([
    ['https://example.com', true],
    ['http://example.com/a?b=1', true],
    ['/about', true],
    ['javascript:alert(1)', false],
    ['data:text/html,x', false],
    ['//evil.example', false],
    ['about', false],
]);

it('validates the rules definition per type', function (FieldType $type, array $rules, bool $ok): void {
    $validator = Validator::make(['rules' => $rules], ['rules' => [new FieldRulesDefinition($type)]]);

    expect($validator->passes())->toBe($ok);
})->with([
    [FieldType::Text, ['data_type' => 'email', 'min' => 1, 'max' => 5], true],
    [FieldType::Textarea, ['data_type' => 'email'], false],
    [FieldType::Text, ['exact' => 3, 'min' => 1], false],
    [FieldType::Text, ['min' => 5, 'max' => 2], false],
    [FieldType::Text, ['data_type' => 'bogus'], false],
    [FieldType::List, ['max' => 5], false],
    [FieldType::Media, ['min' => 5], false],
    [FieldType::Richtext, ['max' => 100], true],
]);
