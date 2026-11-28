<?php

declare(strict_types=1);

use App\Filament\Support\CustomFieldSchemaBuilder;
use App\Models\ContentType;
use App\Models\Field;
use App\Models\Language;
use App\Models\Media;
use App\Models\OptionList;
use App\Models\OptionListItem;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;

beforeEach(function (): void {
    Language::factory()->create(['code' => 'en', 'is_default' => true, 'position' => 1]);
    Language::factory()->create(['code' => 'fr', 'position' => 2]);
    $this->type = ContentType::factory()->create();
});

it('maps every field type to its Filament component in position order', function (): void {
    $list = OptionList::factory()->create();
    OptionListItem::factory()->create(['option_list_id' => $list->id, 'value' => 'a', 'position' => 1]);
    OptionListItem::factory()->create(['option_list_id' => $list->id, 'value' => 'b', 'position' => 2]);

    $definitions = [
        ['text', Field::factory()->text()->neutral(), TextInput::class],
        ['area', Field::factory()->textarea()->neutral(), Textarea::class],
        ['rich', Field::factory()->richtext()->neutral(), RichEditor::class],
        ['single', Field::factory()->list($list)->neutral(), Radio::class],
        ['multi', Field::factory()->list($list, multiple: true)->neutral(), CheckboxList::class],
        ['pic', Field::factory()->media()->neutral(), Select::class],
        ['dir', Field::factory()->directory()->neutral(), Select::class],
    ];

    foreach ($definitions as $index => [$handle, $factory, $class]) {
        assignCustomField($factory->create(['handle' => $handle]), $this->type, required: $handle === 'text', position: $index + 1);
    }

    $components = CustomFieldSchemaBuilder::neutral('content_type', $this->type->id);

    expect(collect($components)->map(fn ($c) => $c::class)->all())->toBe(collect($definitions)->pluck(2)->all())
        ->and(collect($components)->map(fn ($c) => $c->getStatePath(false))->all())->toBe(collect($definitions)->pluck(0)->map(fn (string $h) => "fields.$h")->all())
        ->and($components[0]->isRequired())->toBeTrue()
        ->and($components[1]->isRequired())->toBeFalse()
        ->and($components[0]->getLabel())->toBe(Field::query()->where('handle', 'text')->first()->localizedLabel());
});

it('splits neutral and translatable fields and builds locale state paths', function (): void {
    assignCustomField(Field::factory()->create(['handle' => 'body', 'translatable' => true]), $this->type);
    assignCustomField(Field::factory()->create(['handle' => 'copyright', 'translatable' => false]), $this->type, position: 2);

    $neutral = CustomFieldSchemaBuilder::neutral('content_type', $this->type->id);
    $fr = CustomFieldSchemaBuilder::translatable('content_type', $this->type->id, 'fr', 'translations.fr.fields');

    expect($neutral)->toHaveCount(1)
        ->and($neutral[0]->getStatePath(false))->toBe('fields.copyright')
        ->and($fr)->toHaveCount(1)
        ->and($fr[0]->getStatePath(false))->toBe('translations.fr.fields.body')
        ->and($fr[0]->getHint())->not->toBeNull();
});

it('has no hint on the default locale and returns an empty array without assignments', function (): void {
    assignCustomField(Field::factory()->create(['handle' => 'body', 'translatable' => true]), $this->type);

    $en = CustomFieldSchemaBuilder::translatable('content_type', $this->type->id, 'en', 'translations.en.fields');

    expect($en[0]->getHint())->toBeNull()
        ->and(CustomFieldSchemaBuilder::neutral('content_type', ContentType::factory()->create()->id))->toBe([])
        ->and(CustomFieldSchemaBuilder::for('user', null))->toBe([]);
});

it('isolates owners', function (): void {
    $other = ContentType::factory()->create();
    assignCustomField(Field::factory()->neutral()->create(['handle' => 'blog_only']), $this->type);

    expect(CustomFieldSchemaBuilder::neutral('content_type', $other->id))->toBe([]);
});

it('offers list options and searches media', function (): void {
    $list = OptionList::factory()->create();
    OptionListItem::factory()->create(['option_list_id' => $list->id, 'value' => 'a', 'label' => ['en' => 'Alpha'], 'position' => 1]);
    assignCustomField(Field::factory()->list($list)->neutral()->create(['handle' => 'choice']), $this->type);
    assignCustomField(Field::factory()->media()->neutral()->create(['handle' => 'pic']), $this->type, position: 2);
    $media = Media::factory()->create(['path' => 'uploads/cat.jpg']);

    [$choice, $pic] = CustomFieldSchemaBuilder::neutral('content_type', $this->type->id);

    expect($choice->getOptions())->toBe(['a' => 'Alpha'])
        ->and($pic->getSearchResults('cat'))->toBe([$media->id => 'cat.jpg']);
});

it('renders translatable and neutral fields together for users and the site', function (): void {
    assignCustomField(Field::factory()->create(['handle' => 'bio', 'translatable' => true]), 'user');
    assignCustomField(Field::factory()->neutral()->create(['handle' => 'phone']), 'user', position: 2);

    $components = CustomFieldSchemaBuilder::for('user', null);

    expect($components)->toHaveCount(2)
        ->and($components[0]->getStatePath(false))->toBe('fields.bio')
        ->and($components[1]->getStatePath(false))->toBe('fields.phone');
});
