<?php

declare(strict_types=1);

use App\Actions\Fields\SaveCustomFieldValues;
use App\Enums\FieldType;
use App\Models\Content;
use App\Models\ContentTranslation;
use App\Models\ContentType;
use App\Models\Field;
use App\Models\Language;
use App\Models\Media;
use App\Models\MediaType;
use App\Models\OptionList;
use App\Models\OptionListItem;
use App\Models\SiteSettings;
use App\Models\User;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    Language::factory()->create(['code' => 'en', 'is_default' => true, 'position' => 1]);
    Language::factory()->create(['code' => 'fr', 'position' => 2]);
    $this->type = ContentType::factory()->create();
    $this->content = Content::factory()->create(['content_type_id' => $this->type->id]);
    $this->en = ContentTranslation::factory()->for($this->content)->create(['locale' => 'en']);
});

function ownField(string $handle, bool $translatable, array $attributes = [], bool $required = false): Field
{
    $field = Field::factory()->create(array_merge(['handle' => $handle, 'translatable' => $translatable], $attributes));
    assignCustomField($field, test()->type, null, $required, Field::query()->count());

    return $field;
}

it('validates lists and stores multiple values as an array', function (): void {
    $list = OptionList::factory()->create();
    OptionListItem::factory()->create(['option_list_id' => $list->id, 'value' => 'a']);
    OptionListItem::factory()->create(['option_list_id' => $list->id, 'value' => 'b']);
    ownField('one', false, ['type' => FieldType::List, 'option_list_id' => $list->id]);
    ownField('many', false, ['type' => FieldType::List, 'option_list_id' => $list->id, 'multiple' => true]);
    $action = app(SaveCustomFieldValues::class);

    expect(fn () => $action->handle($this->content, ['one' => 'zz']))->toThrow(ValidationException::class)
        ->and(fn () => $action->handle($this->content, ['many' => ['a', 'zz']]))->toThrow(ValidationException::class);

    $action->handle($this->content, ['one' => 'a', 'many' => ['a', 'b', 'a']]);

    expect($this->content->fresh()->fields)->toBe(['one' => 'a', 'many' => ['a', 'b']]);
});

it('validates media ids and directories', function (): void {
    ownField('hero', false, ['type' => FieldType::Media]);
    ownField('folder', false, ['type' => FieldType::Directory]);
    $media = Media::factory()->create(['directory' => 'uploads']);
    $trashed = Media::factory()->create();
    $trashed->delete();
    $action = app(SaveCustomFieldValues::class);

    expect(fn () => $action->handle($this->content, ['hero' => $trashed->id]))->toThrow(ValidationException::class)
        ->and(fn () => $action->handle($this->content, ['hero' => 9999]))->toThrow(ValidationException::class)
        ->and(fn () => $action->handle($this->content, ['folder' => '../x']))->toThrow(ValidationException::class);

    $action->handle($this->content, ['hero' => (string) $media->id, 'folder' => 'uploads']);
    expect($this->content->fresh()->fields)->toBe(['hero' => $media->id, 'folder' => 'uploads']);

    $action->handle($this->content, ['folder' => '/']);
    expect($this->content->fresh()->fields)->toBe(['hero' => $media->id]);
});

it('ignores client supplied definitions and drops unassigned handles', function (): void {
    ownField('copyright', false, required: true);
    ownField('description', true);
    $action = app(SaveCustomFieldValues::class);

    expect(fn () => $action->handle($this->content, ['copyright' => '', 'required' => false, 'rules' => []]))
        ->toThrow(ValidationException::class)
        ->and(fn () => $action->handle($this->content, ['copyright' => 'ok', 'description' => 'wrong scope']))
        ->toThrow(ValidationException::class)
        ->and(fn () => $action->handle($this->content, ['copyright' => 'ok'], ['en' => ['copyright' => 'wrong scope']]))
        ->toThrow(ValidationException::class);

    $action->handle($this->content, ['copyright' => 'ok', 'unassigned' => 'x']);

    expect($this->content->fresh()->fields)->toBe(['copyright' => 'ok']);
});

it('rejects inactive locales', function (): void {
    ownField('description', true);

    app(SaveCustomFieldValues::class)->handle($this->content, [], ['xx' => ['description' => 'x']]);
})->throws(ValidationException::class);

it('is atomic: nothing is written when any value is invalid', function (): void {
    ownField('copyright', false);
    ownField('description', true, ['rules' => ['max' => 3]]);

    expect(fn () => app(SaveCustomFieldValues::class)->handle($this->content, ['copyright' => 'ACME'], ['en' => ['description' => 'too long']]))
        ->toThrow(ValidationException::class);

    expect($this->content->fresh()->fields)->toBeNull()->and($this->en->fresh()->fields)->toBeNull();
});

it('validates without persisting when asked', function (): void {
    ownField('copyright', false);

    $result = app(SaveCustomFieldValues::class)->handle($this->content, ['copyright' => ' ACME '], persist: false);

    expect($result['neutral'])->toBe(['copyright' => 'ACME'])->and($this->content->fresh()->fields)->toBeNull();
});
