<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Enums\BlockType;
use App\Models\ContentType;
use App\Models\Tag;
use App\Rules\SafeLink;
use App\Support\ImagePresetOptions;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;

/**
 * The Filament inputs of every block type (spec 03 section 4.2; image sizes from spec 05 section 3.5).
 * Rules shown here are UX only; BlockType::rules() is enforced by SaveContentBlocks.
 */
class ContentBlockSchemas
{
    /**
     * @return list<Component>
     */
    public static function for(BlockType $type): array
    {
        return match ($type) {
            BlockType::Hero => self::hero(),
            BlockType::RichText => [
                RichEditor::make('body')->required()->toolbarButtons(CustomFieldSchemaBuilder::RICHTEXT_TOOLBAR)->fileAttachments(false),
            ],
            BlockType::MediaEmbed => self::mediaEmbed(),
            BlockType::CallToAction => [
                TextInput::make('heading')->required()->maxLength(150),
                Textarea::make('text')->maxLength(500),
                TextInput::make('button_label')->required()->maxLength(60),
                TextInput::make('button_url')->required()->maxLength(2048)->rule(new SafeLink),
                Select::make('style')->options(['primary' => 'Primary', 'secondary' => 'Secondary'])->default('primary')->required(),
            ],
            BlockType::ContentListing => self::contentListing(),
        };
    }

    /**
     * @return list<Component>
     */
    private static function hero(): array
    {
        return [
            TextInput::make('heading')->required()->maxLength(150),
            TextInput::make('subheading')->maxLength(255),
            MediaSelect::make('image_id', imagesOnly: true)->live(),
            Select::make('image_size')
                ->options(fn (): array => ImagePresetOptions::all())
                ->default('large')
                ->visible(fn (Get $get): bool => filled($get('image_id'))),
            TextInput::make('button_label')->maxLength(60),
            TextInput::make('button_url')->maxLength(2048)->rule(new SafeLink),
            Select::make('alignment')->options(['left' => 'Left', 'center' => 'Center'])->default('center')->required(),
        ];
    }

    /**
     * @return list<Component>
     */
    private static function mediaEmbed(): array
    {
        return [
            Radio::make('source')->options(['media' => 'Media library', 'url' => 'Video URL'])->default('media')->required()->live(),
            MediaSelect::make('media_id')
                ->visible(fn (Get $get): bool => $get('source') === 'media')
                ->required(fn (Get $get): bool => $get('source') === 'media'),
            Select::make('size')
                ->options(fn (): array => ImagePresetOptions::all())
                ->default('medium')
                ->visible(fn (Get $get): bool => $get('source') === 'media'),
            TextInput::make('url')
                ->url()
                ->maxLength(2048)
                ->visible(fn (Get $get): bool => $get('source') === 'url')
                ->required(fn (Get $get): bool => $get('source') === 'url'),
            TextInput::make('caption')->maxLength(255),
        ];
    }

    /**
     * @return list<Component>
     */
    private static function contentListing(): array
    {
        return [
            Select::make('content_type_id')
                ->options(fn (): array => ContentType::query()->orderBy('handle')->get()->mapWithKeys(fn (ContentType $type): array => [$type->id => $type->handle])->all())
                ->required(),
            Select::make('tag_id')
                ->options(fn (): array => Tag::query()->orderBy('slug')->pluck('slug', 'id')->all())
                ->placeholder('Any tag'),
            TextInput::make('limit')->numeric()->integer()->default(6)->minValue(1)->maxValue((int) config('cms.blocks.listing_max_items'))->required(),
            Select::make('order')->options(['newest' => 'Newest first', 'position' => 'Position', 'title' => 'Title'])->default('newest')->required(),
            Toggle::make('show_excerpt'),
        ];
    }
}
