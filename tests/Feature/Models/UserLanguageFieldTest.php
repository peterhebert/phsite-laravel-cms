<?php

declare(strict_types=1);

use App\Enums\FieldType;
use App\Enums\Role;
use App\Models\Content;
use App\Models\ContentType;
use App\Models\Field;
use App\Models\FieldAssignment;
use App\Models\Language;
use App\Models\OptionList;
use App\Models\OptionListItem;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\ClassMorphViolationException;

it('casts the user role to the Role enum', function (): void {
    $admin = User::factory()->admin()->create()->fresh();

    expect($admin->role)->toBe(Role::Admin)
        ->and($admin->isAdmin())->toBeTrue()
        ->and(User::factory()->editor()->create()->fresh()->isAdmin())->toBeFalse()
        ->and(fn () => User::factory()->make(['role' => 'bogus'])->role)->toThrow(ValueError::class);
});

it('does not allow mass assigning the user role', function (): void {
    $user = new User;

    expect($user->isFillable('role'))->toBeFalse()
        ->and($user->isFillable('name'))->toBeTrue();
});

it('links a user to a language and their contents', function (): void {
    Language::factory()->create(['code' => 'fr']);
    $user = User::factory()->create(['locale' => 'fr']);
    Content::factory()->for($user, 'author')->create();

    expect($user->language->code)->toBe('fr')
        ->and($user->contents)->toHaveCount(1);
});

it('names a language through symfony intl', function (): void {
    $fr = Language::factory()->create(['code' => 'fr']);

    expect($fr->name('en'))->toBe('French')
        ->and($fr->name('fr'))->toBe('français');
});

it('scopes active and default languages', function (): void {
    Language::factory()->create(['code' => 'en', 'is_default' => true, 'is_active' => true]);
    Language::factory()->create(['code' => 'fr', 'is_active' => false]);

    expect(Language::active()->pluck('code')->all())->toBe(['en'])
        ->and(Language::default()->first()->code)->toBe('en');
});

it('translates labels with fallback to the app fallback locale', function (): void {
    $field = Field::factory()->create(['label' => ['en' => 'Body', 'fr' => 'Corps']]);

    app()->setLocale('fr');
    expect($field->label)->toBe('Corps');

    app()->setLocale('de');
    expect($field->label)->toBe('Body');
});

it('orders option list items by position', function (): void {
    $list = OptionList::factory()->create(['handle' => 'link_style']);
    OptionListItem::factory()->for($list, 'list')->create(['value' => 'b', 'position' => 2]);
    OptionListItem::factory()->for($list, 'list')->create(['value' => 'a', 'position' => 1]);

    expect($list->items->pluck('value')->all())->toBe(['a', 'b']);
});

it('stores the morph alias for field assignment owners', function (): void {
    $type = ContentType::factory()->create();
    $field = Field::factory()->create();
    $assignment = new FieldAssignment(['field_id' => $field->id, 'required' => true, 'position' => 1]);
    $assignment->owner()->associate($type);
    $assignment->save();

    expect($assignment->fresh()->owner_type)->toBe('content_type')
        ->and($assignment->fresh()->owner->is($type))->toBeTrue()
        ->and($type->fieldAssignments)->toHaveCount(1)
        ->and($field->assignments)->toHaveCount(1)
        ->and($assignment->field->is($field))->toBeTrue();
});

it('throws when an unmapped model owns a field assignment', function (): void {
    (new FieldAssignment)->owner()->associate(Tag::factory()->create());
})->throws(ClassMorphViolationException::class);

it('orders assignments for an owner by position', function (): void {
    $type = ContentType::factory()->create();
    $b = FieldAssignment::factory()->forOwner($type)->create(['position' => 2]);
    $a = FieldAssignment::factory()->forOwner($type)->create(['position' => 1]);
    FieldAssignment::factory()->create(['owner_type' => 'site', 'owner_id' => 1]);

    expect(FieldAssignment::forOwner('content_type', $type->id)->pluck('id')->all())->toBe([$a->id, $b->id]);
});

it('builds validation rules from a field definition', function (): void {
    $text = Field::factory()->create(['type' => FieldType::Text, 'rules' => ['data_type' => 'email', 'max' => 100]]);
    $media = Field::factory()->create(['type' => FieldType::Media]);
    $list = Field::factory()->create(['type' => FieldType::List, 'multiple' => true]);
    $optionList = OptionList::factory()->create();
    OptionListItem::factory()->for($optionList, 'list')->create(['value' => 'primary']);
    $list->optionList()->associate($optionList)->save();

    $textRules = $text->validationRules(true);
    $listRules = $list->fresh()->validationRules(false);

    expect($textRules[$text->handle][0])->toBe('required')
        ->and($textRules[$text->handle])->toContain('string', 'max:100', 'email:rfc')
        ->and($text->validationRules(false, 'en.email')['en.email'][0])->toBe('nullable')
        ->and($listRules[$list->handle])->toContain('array')
        ->and($listRules["{$list->handle}.*"])->toContain('string')
        ->and($media->validationRules(false)[$media->handle])->toContain('integer');
});
