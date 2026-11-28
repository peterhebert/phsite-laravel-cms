<?php

declare(strict_types=1);

namespace App\Filament\Resources\OptionLists\Schemas;

use App\Filament\Support\TranslatedLabelInputs;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class OptionListForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('handle')
                ->required()
                ->maxLength(100)
                ->regex('/^[a-z][a-z0-9_-]*$/')
                ->unique('option_lists', 'handle')
                ->visibleOn('create'),
            TextInput::make('handle')
                ->disabled()
                ->dehydrated(false)
                ->visibleOn('edit'),
            TranslatedLabelInputs::make('label'),
            Repeater::make('items')
                ->reorderable()
                ->reorderableWithButtons()
                ->collapsible()
                ->itemLabel(fn (array $state): ?string => $state['value'] ?? null)
                ->addActionLabel('Add item')
                ->columnSpanFull()
                ->schema([
                    Hidden::make('persisted')->default(false)->dehydrated(false),
                    TextInput::make('value')
                        ->required()
                        ->maxLength(100)
                        ->regex('/^[A-Za-z0-9._-]+$/')
                        ->distinct()
                        ->disabled(fn (Get $get): bool => (bool) $get('persisted'))
                        ->dehydrated(),
                    TranslatedLabelInputs::make('label'),
                ]),
        ]);
    }
}
