<?php

declare(strict_types=1);

use App\Enums\BlockType;
use App\Filament\Pages\ManageSiteSettings;
use App\Filament\Support\ContentBlocksBuilder;
use App\Models\Language;
use App\Models\SiteSettings;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Validator;

beforeEach(function (): void {
    Language::factory()->create(['code' => 'en', 'is_default' => true, 'position' => 1]);
});

/**
 * @return list<string> names of a block's input components
 */
function blockInputNames(Builder $builder, BlockType $type): array
{
    return collect(blockInputs($builder, $type))->map->getName()->all();
}

/**
 * Every input of a block, including ones hidden until another input is filled in.
 *
 * @return list<Component>
 */
function blockInputs(Builder $builder, BlockType $type): array
{
    return $builder->getBlock($type->value)->getChildSchema()->getComponents(withActions: false, withHidden: true);
}

/**
 * A Filament block can only read its children once the builder sits inside a schema.
 */
function mountedBuilder(string $statePath = 'content_blocks'): Builder
{
    $builder = ContentBlocksBuilder::make($statePath);
    $schema = Schema::make(app(ManageSiteSettings::class))->components([$builder]);
    $schema->getComponents();

    return $builder;
}

it('defines exactly the five block types', function (): void {
    expect(collect(BlockType::cases())->map->value->all())
        ->toBe(['hero', 'rich_text', 'media_embed', 'call_to_action', 'content_listing']);
});

it('builds a builder with one block per type in a bounded list', function (): void {
    $builder = mountedBuilder('translations.en.content_blocks');

    expect($builder)->toBeInstanceOf(Builder::class)
        ->and(collect($builder->getBlocks())->map->getName()->all())->toBe(['hero', 'rich_text', 'media_embed', 'call_to_action', 'content_listing'])
        ->and($builder->getMaxItems())->toBe(50)
        ->and($builder->getStatePath(false))->toBe('translations.en.content_blocks');
});

it('exposes the data keys of every block', function (): void {
    $builder = mountedBuilder();

    expect(blockInputNames($builder, BlockType::Hero))->toBe(['heading', 'subheading', 'image_id', 'image_size', 'button_label', 'button_url', 'alignment'])
        ->and(blockInputNames($builder, BlockType::RichText))->toBe(['body'])
        ->and(blockInputNames($builder, BlockType::MediaEmbed))->toBe(['source', 'media_id', 'size', 'url', 'caption'])
        ->and(blockInputNames($builder, BlockType::CallToAction))->toBe(['heading', 'text', 'button_label', 'button_url', 'style'])
        ->and(blockInputNames($builder, BlockType::ContentListing))->toBe(['content_type_id', 'tag_id', 'limit', 'order', 'show_excerpt']);
});

it('offers every image preset plus original for hero and media embed sizes', function (): void {
    $settings = SiteSettings::get();
    $settings->update(['image_sizes' => $settings->image_sizes + ['banner' => ['mode' => 'crop', 'width' => 1200, 'height' => 300]]]);
    $builder = mountedBuilder();

    foreach ([[BlockType::Hero, 'image_size', 'large'], [BlockType::MediaEmbed, 'size', 'medium']] as [$type, $name, $default]) {
        $select = collect(blockInputs($builder, $type))->first(fn ($c) => $c->getName() === $name);

        expect($select)->toBeInstanceOf(Select::class)
            ->and(array_keys($select->getOptions()))->toBe(['thumb', 'small', 'medium', 'large', 'banner', 'original'])
            ->and($select->getOptions()['banner'])->toContain('banner')->toContain('crop 1200×300')
            ->and($select->getOptions()['medium'])->toContain('scale 480')
            ->and($select->getDefaultState())->toBe($default);
    }
});

it('derives rules for each data key from the block type', function (): void {
    $hero = BlockType::Hero->rules();
    $listing = BlockType::ContentListing->rules();

    expect(array_keys($hero))->toBe(['heading', 'subheading', 'image_id', 'image_size', 'button_label', 'button_url', 'alignment'])
        ->and($hero['heading'])->toContain('required')
        ->and($listing['limit'])->toContain('max:24')
        ->and(BlockType::RichText->rules())->toHaveKey('body');
});

it('allows the current presets and original as image sizes only', function (): void {
    $rules = BlockType::Hero->rules()['image_size'];
    $validator = fn (string $size) => Validator::make(['image_size' => $size], ['image_size' => $rules])->passes();

    expect($validator('large'))->toBeTrue()
        ->and($validator('original'))->toBeTrue()
        ->and($validator('nope'))->toBeFalse();
});
