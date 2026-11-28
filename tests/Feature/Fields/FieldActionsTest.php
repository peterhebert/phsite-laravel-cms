<?php

declare(strict_types=1);

use App\Actions\Fields\DeleteField;
use App\Actions\Fields\SaveField;
use App\Enums\FieldType;
use App\Exceptions\FieldInUseException;
use App\Models\Content;
use App\Models\Field;
use App\Models\FieldAssignment;
use App\Models\Language;
use App\Models\OptionList;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    Language::factory()->create(['code' => 'en', 'is_default' => true, 'position' => 1]);
    Language::factory()->create(['code' => 'fr', 'position' => 2]);
    $this->actingAs(User::factory()->admin()->create());
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function fieldData(array $overrides = []): array
{
    return array_merge([
        'handle' => 'subtitle_alt',
        'type' => 'text',
        'label' => ['en' => 'Alt subtitle', 'fr' => 'Sous-titre'],
        'translatable' => true,
        'multiple' => false,
        'option_list_id' => null,
        'rules' => null,
    ], $overrides);
}

it('creates a field with translated labels', function (): void {
    $field = app(SaveField::class)->handle(null, fieldData());

    expect($field->exists)->toBeTrue()
        ->and($field->type)->toBe(FieldType::Text)
        ->and($field->getTranslation('label', 'fr'))->toBe('Sous-titre')
        ->and($field->assignments()->count())->toBe(0);
});

it('rejects invalid handles', function (string $handle): void {
    Field::factory()->create(['handle' => 'taken']);

    app(SaveField::class)->handle(null, fieldData(['handle' => $handle]));
})->with(['Body', '1abc', 'my-field', 'title', 'fr', 'taken'])->throws(ValidationException::class);

it('never changes the handle', function (): void {
    $field = Field::factory()->create(['handle' => 'original']);

    app(SaveField::class)->handle($field, fieldData(['handle' => 'changed']));

    expect($field->fresh()->handle)->toBe('original');
});

it('ignores locked attributes while assigned but updates label and rules', function (): void {
    $list = OptionList::factory()->create();
    $field = Field::factory()->create(['handle' => 'f', 'translatable' => true]);
    FieldAssignment::factory()->create(['field_id' => $field->id]);

    app(SaveField::class)->handle($field, fieldData([
        'type' => 'list', 'translatable' => false, 'multiple' => true, 'option_list_id' => $list->id,
        'label' => ['en' => 'New label'], 'rules' => ['max' => 10],
    ]));

    $field->refresh();

    expect($field->type)->toBe(FieldType::Text)
        ->and($field->translatable)->toBeTrue()
        ->and($field->multiple)->toBeFalse()
        ->and($field->option_list_id)->toBeNull()
        ->and($field->getTranslation('label', 'en'))->toBe('New label')
        ->and($field->rules)->toBe(['max' => 10]);
});

it('allows changing everything while unassigned', function (): void {
    $list = OptionList::factory()->create();
    $field = Field::factory()->create(['handle' => 'f']);

    app(SaveField::class)->handle($field, fieldData([
        'type' => 'list', 'translatable' => false, 'multiple' => true, 'option_list_id' => $list->id,
    ]));

    expect($field->fresh())
        ->type->toBe(FieldType::List)
        ->translatable->toBeFalse()
        ->multiple->toBeTrue()
        ->option_list_id->toBe($list->id);
});

it('requires an option list for list fields', function (): void {
    app(SaveField::class)->handle(null, fieldData(['type' => 'list']));
})->throws(ValidationException::class);

it('nulls multiple and option list for other types', function (): void {
    $list = OptionList::factory()->create();

    $field = app(SaveField::class)->handle(null, fieldData(['multiple' => true, 'option_list_id' => $list->id]));

    expect($field->multiple)->toBeFalse()->and($field->option_list_id)->toBeNull();
});

it('validates the rules definition', function (string $type, array $rules): void {
    app(SaveField::class)->handle(null, fieldData(['type' => $type, 'rules' => $rules]));
})->with([
    'data type on textarea' => ['textarea', ['data_type' => 'email']],
    'exact with min' => ['text', ['exact' => 3, 'min' => 1]],
    'min above max' => ['text', ['min' => 5, 'max' => 2]],
])->throws(ValidationException::class);

it('stores null rules when every key is empty and drops empty keys', function (): void {
    $empty = app(SaveField::class)->handle(null, fieldData(['rules' => ['data_type' => '', 'min' => null, 'max' => '', 'exact' => null]]));
    $partial = app(SaveField::class)->handle(null, fieldData(['handle' => 'other', 'rules' => ['data_type' => 'email', 'min' => '', 'max' => '40']]));

    expect($empty->fresh()->rules)->toBeNull()
        ->and($partial->fresh()->rules)->toBe(['data_type' => 'email', 'max' => 40]);
});

it('blocks deleting a field with assignments but keeps stored values on delete', function (): void {
    $assigned = Field::factory()->create();
    FieldAssignment::factory()->create(['field_id' => $assigned->id]);
    $free = Field::factory()->create(['handle' => 'orphan']);
    $content = Content::factory()->create(['fields' => ['orphan' => 'kept']]);

    expect(fn () => app(DeleteField::class)->handle($assigned))->toThrow(FieldInUseException::class)
        ->and(Field::query()->whereKey($assigned->id)->exists())->toBeTrue();

    app(DeleteField::class)->handle($free);

    expect(Field::query()->whereKey($free->id)->exists())->toBeFalse()
        ->and($content->fresh()->fields)->toBe(['orphan' => 'kept']);
});

it('requires manage-structure', function (): void {
    $this->actingAs(User::factory()->editor()->create());

    app(SaveField::class)->handle(null, fieldData());
})->throws(AuthorizationException::class);

it('requires manage-structure to delete', function (): void {
    $field = Field::factory()->create();
    $this->actingAs(User::factory()->editor()->create());

    app(DeleteField::class)->handle($field);
})->throws(AuthorizationException::class);
