<?php

declare(strict_types=1);

use App\Enums\FieldDataType;
use App\Enums\FieldType;
use App\Models\Field;
use App\Models\FieldAssignment;
use App\Models\Language;
use App\Models\Media;
use App\Models\OptionList;
use App\Models\OptionListItem;
use Illuminate\Support\Facades\Validator;

function fieldPasses(Field $field, mixed $value, bool $required = false): bool
{
    return Validator::make(
        [$field->handle => $value],
        $field->validationRules($required),
    )->passes();
}

beforeEach(function (): void {
    Language::factory()->create(['code' => 'en', 'is_default' => true, 'position' => 1]);
});

it('mirrors the legacy data type list', function (): void {
    expect(collect(FieldDataType::cases())->map->value->all())->toBe([
        'alpha', 'alpha_numeric', 'alpha_dash', 'alpha_num_spaces', 'numeric', 'integer', 'natural',
        'natural_no_zero', 'email', 'emails', 'ip', 'date', 'timezone', 'language', 'url', 'path_dir', 'path_file',
    ]);
});

it('exposes field type capabilities', function (): void {
    expect(FieldType::Text->supportsDataType())->toBeTrue()
        ->and(FieldType::Textarea->supportsDataType())->toBeFalse()
        ->and(FieldType::Richtext->supportsLength())->toBeTrue()
        ->and(FieldType::List->supportsLength())->toBeFalse()
        ->and(FieldType::List->usesOptionList())->toBeTrue()
        ->and(FieldType::Media->usesOptionList())->toBeFalse();
});

it('puts required or nullable first', function (): void {
    $field = Field::factory()->create();

    expect($field->validationRules(true)[$field->handle][0])->toBe('required')
        ->and($field->validationRules(false)[$field->handle][0])->toBe('nullable');
});

it('requires non-empty values', function (mixed $value): void {
    expect(fieldPasses(Field::factory()->create(), $value, true))->toBeFalse();
})->with(['', null, '   ']);

it('treats the string zero as a value', function (): void {
    expect(fieldPasses(Field::factory()->create(), '0', true))->toBeTrue();
});

it('validates data types', function (string $type, mixed $valid, mixed $invalid): void {
    Language::factory()->inactive()->create(['code' => 'de', 'position' => 2]);
    $field = Field::factory()->create(['rules' => ['data_type' => $type]]);

    expect(fieldPasses($field, $valid))->toBeTrue("$type should accept ".json_encode($valid))
        ->and(fieldPasses($field, $invalid))->toBeFalse("$type should reject ".json_encode($invalid));
})->with([
    ['alpha', 'abc', 'ab1'],
    ['alpha_numeric', 'ab1', 'a b'],
    ['alpha_dash', 'a-b_1', 'a b'],
    ['alpha_num_spaces', 'Ab 1_-', 'a!'],
    ['numeric', '1.5', 'x'],
    ['integer', '12', '1.5'],
    ['natural', '0', '-1'],
    ['natural_no_zero', '1', '0'],
    ['email', 'a@b.co', 'a@'],
    ['emails', 'a@b.co, c@d.org', 'a@b.co, nope'],
    ['ip', '127.0.0.1', '999.1.1.1'],
    ['date', '2026-01-31', 'not a date'],
    ['timezone', 'Europe/Paris', 'Mars/Base'],
    ['language', 'en', 'de'],
    ['url', 'https://example.com/x', 'javascript:alert(1)'],
]);

it('measures length in characters', function (): void {
    $between = Field::factory()->create(['rules' => ['min' => 3, 'max' => 5]]);
    $exact = Field::factory()->create(['rules' => ['exact' => 4]]);
    $integer = Field::factory()->create(['rules' => ['data_type' => 'integer', 'min' => 3]]);

    expect(fieldPasses($between, 'ab'))->toBeFalse()
        ->and(fieldPasses($between, 'abcdef'))->toBeFalse()
        ->and(fieldPasses($between, 'abc'))->toBeTrue()
        ->and(fieldPasses($exact, 'abc'))->toBeFalse()
        ->and(fieldPasses($exact, 'abcde'))->toBeFalse()
        ->and(fieldPasses($exact, 'abcd'))->toBeTrue()
        ->and(fieldPasses($exact, 'éééé'))->toBeTrue()
        ->and(fieldPasses($integer, '12'))->toBeFalse()
        ->and(fieldPasses($integer, '123'))->toBeTrue();
});

it('measures richtext length on stripped text', function (): void {
    $field = Field::factory()->create(['type' => FieldType::Richtext, 'rules' => ['min' => 3]]);

    expect(fieldPasses($field, '<p><b>a</b></p>'))->toBeFalse()
        ->and(fieldPasses($field, '<p>abc</p>'))->toBeTrue();
});

it('validates single and multiple lists', function (): void {
    $list = OptionList::factory()->create();
    OptionListItem::factory()->create(['option_list_id' => $list->id, 'value' => 'a']);
    OptionListItem::factory()->create(['option_list_id' => $list->id, 'value' => 'b']);

    $single = Field::factory()->create(['type' => FieldType::List, 'option_list_id' => $list->id]);
    $multiple = Field::factory()->create(['type' => FieldType::List, 'option_list_id' => $list->id, 'multiple' => true]);

    expect(fieldPasses($single, 'a'))->toBeTrue()
        ->and(fieldPasses($single, 'zz'))->toBeFalse()
        ->and(fieldPasses($multiple, ['a', 'b']))->toBeTrue()
        ->and(fieldPasses($multiple, ['a', 'zz']))->toBeFalse()
        ->and(fieldPasses($multiple, [], true))->toBeFalse();
});

it('validates media ids against non-trashed media', function (): void {
    $field = Field::factory()->create(['type' => FieldType::Media]);
    $live = Media::factory()->create();
    $trashed = Media::factory()->create();
    $trashed->delete();

    expect(fieldPasses($field, $live->id))->toBeTrue()
        ->and(fieldPasses($field, $trashed->id))->toBeFalse()
        ->and(fieldPasses($field, 9999))->toBeFalse();
});

it('validates directories', function (): void {
    Media::factory()->create(['directory' => 'uploads']);
    $field = Field::factory()->create(['type' => FieldType::Directory]);

    expect(fieldPasses($field, 'uploads'))->toBeTrue()
        ->and(fieldPasses($field, '../x'))->toBeFalse()
        ->and(fieldPasses($field, 'unknown'))->toBeFalse();
});

it('supports a custom attribute name', function (): void {
    $field = Field::factory()->create(['rules' => ['max' => 3]]);

    expect(array_keys($field->validationRules(false, 'en.title')))->toBe(['en.title']);
});

it('reports locked state from assignments', function (): void {
    $field = Field::factory()->create();
    expect($field->isLocked())->toBeFalse();

    FieldAssignment::factory()->create(['field_id' => $field->id]);
    expect($field->isLocked())->toBeTrue();
});

it('reads reserved handles from config', function (): void {
    expect(Field::reservedHandles())->toContain('title', 'slug');
});
