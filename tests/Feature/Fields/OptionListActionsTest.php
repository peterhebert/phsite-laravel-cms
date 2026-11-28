<?php

declare(strict_types=1);

use App\Actions\Fields\DeleteOptionList;
use App\Actions\Fields\SaveOptionList;
use App\Exceptions\OptionListInUseException;
use App\Models\Field;
use App\Models\OptionList;
use App\Models\OptionListItem;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->actingAs(User::factory()->admin()->create());
});

function listItem(string $value): array
{
    return ['value' => $value, 'label' => ['en' => ucfirst($value)]];
}

it('creates a list with items positioned in visual order', function (): void {
    $list = app(SaveOptionList::class)->handle(null, [
        'handle' => 'link_style', 'label' => ['en' => 'Link style'],
    ], [listItem('b'), listItem('a'), listItem('c')]);

    expect($list->items()->pluck('value', 'position')->all())->toBe([1 => 'b', 2 => 'a', 3 => 'c'])
        ->and($list->getTranslation('label', 'en'))->toBe('Link style');
});

it('renumbers on reorder without nulls or duplicates', function (): void {
    $action = app(SaveOptionList::class);
    $list = $action->handle(null, ['handle' => 'l', 'label' => ['en' => 'L']], [listItem('a'), listItem('b'), listItem('c')]);

    $action->handle($list, ['label' => ['en' => 'L']], [listItem('c'), listItem('b'), listItem('a')]);

    expect($list->items()->pluck('value', 'position')->all())->toBe([1 => 'c', 2 => 'b', 3 => 'a']);
});

it('keeps existing item values and removes dropped items', function (): void {
    $action = app(SaveOptionList::class);
    $list = $action->handle(null, ['handle' => 'l', 'label' => ['en' => 'L']], [listItem('a'), listItem('b')]);
    $originalId = $list->items()->where('value', 'a')->value('id');

    $action->handle($list, ['label' => ['en' => 'L']], [['value' => 'a', 'label' => ['en' => 'Renamed']]]);

    expect(OptionListItem::query()->where('option_list_id', $list->id)->count())->toBe(1)
        ->and(OptionListItem::query()->find($originalId)->getTranslation('label', 'en'))->toBe('Renamed');
});

it('never changes the handle of an existing list', function (): void {
    $action = app(SaveOptionList::class);
    $list = $action->handle(null, ['handle' => 'l', 'label' => ['en' => 'L']], []);

    $action->handle($list, ['handle' => 'other', 'label' => ['en' => 'L2']], []);

    expect($list->fresh()->handle)->toBe('l');
});

it('validates items', function (array $items): void {
    app(SaveOptionList::class)->handle(null, ['handle' => 'l', 'label' => ['en' => 'L']], $items);
})->with([
    'duplicate' => [[listItem('a'), listItem('a')]],
    'bad characters' => [[listItem('a b')]],
    'too long' => [[listItem(str_repeat('a', 101))]],
])->throws(ValidationException::class);

it('allows the same value in another list', function (): void {
    $action = app(SaveOptionList::class);
    $action->handle(null, ['handle' => 'one', 'label' => ['en' => 'One']], [listItem('a')]);
    $two = $action->handle(null, ['handle' => 'two', 'label' => ['en' => 'Two']], [listItem('a')]);

    expect($two->items()->count())->toBe(1);
});

it('validates the handle', function (string $handle): void {
    app(SaveOptionList::class)->handle(null, ['handle' => $handle, 'label' => ['en' => 'L']], []);
})->with(['Upper', '1abc', 'with space'])->throws(ValidationException::class);

it('blocks deleting a list in use', function (): void {
    $list = OptionList::factory()->create();
    Field::factory()->create(['option_list_id' => $list->id]);

    expect(fn () => app(DeleteOptionList::class)->handle($list))->toThrow(OptionListInUseException::class)
        ->and(OptionList::query()->count())->toBe(1);
});

it('deletes an unused list with its items', function (): void {
    $list = OptionList::factory()->create();
    OptionListItem::factory()->create(['option_list_id' => $list->id]);

    app(DeleteOptionList::class)->handle($list);

    expect(OptionList::query()->count())->toBe(0)->and(OptionListItem::query()->count())->toBe(0);
});

it('requires manage-structure', function (): void {
    $this->actingAs(User::factory()->editor()->create());

    app(SaveOptionList::class)->handle(null, ['handle' => 'l', 'label' => ['en' => 'L']], []);
})->throws(AuthorizationException::class);
