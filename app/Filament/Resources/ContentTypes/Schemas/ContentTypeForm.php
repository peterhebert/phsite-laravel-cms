<?php

declare(strict_types=1);

namespace App\Filament\Resources\ContentTypes\Schemas;

use App\Filament\Support\TranslatedLabelInputs;
use App\Models\ContentType;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class ContentTypeForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('handle')
                ->required()
                ->maxLength(50)
                ->regex('/^[a-z][a-z0-9_]*$/')
                ->unique('content_types', 'handle')
                ->visibleOn('create'),
            TextInput::make('handle')
                ->disabled()
                ->dehydrated(false)
                ->visibleOn('edit'),
            TranslatedLabelInputs::make('label'),
            TextInput::make('template')
                ->required()
                ->maxLength(100)
                ->regex('/^content\.[a-z][a-z0-9_]*$/')
                ->helperText('Theme view, e.g. content.static_page'),
            Toggle::make('is_index')
                ->label('Index (listing) type')
                ->live()
                ->helperText('An index type lists its children, for example a blog, and cannot have a parent type.'),
            Select::make('parent_type_id')
                ->label('Required parent type')
                ->options(fn (?ContentType $record): array => ContentType::query()
                    ->when($record !== null, fn ($query) => $query->whereKeyNot($record?->getKey()))
                    ->get()
                    ->mapWithKeys(fn (ContentType $type): array => [$type->id => $type->getTranslation('label', app()->getLocale())])
                    ->all())
                ->placeholder('None')
                ->helperText('A type that is the parent of another type should normally be an index type.')
                ->hidden(fn (Get $get): bool => (bool) $get('is_index')),
            Toggle::make('show_on_home')->default(true),
            Toggle::make('in_feed')->default(true),
            Toggle::make('children_in_menu')->default(true),
            Toggle::make('has_blocks')->default(false),
        ]);
    }
}
