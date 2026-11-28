<?php

declare(strict_types=1);

namespace App\Filament\Resources\Fields\Schemas;

use App\Enums\FieldDataType;
use App\Enums\FieldType;
use App\Filament\Support\TranslatedLabelInputs;
use App\Models\Field;
use App\Models\OptionList;
use App\Rules\ReservedFieldHandle;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

class FieldForm
{
    public static function configure(Schema $schema): Schema
    {
        $isType = fn (Get $get, FieldType ...$types): bool => in_array(FieldType::tryFrom((string) $get('type')), $types, true);
        $locked = fn (?Model $record): bool => $record instanceof Field && $record->isLocked();

        return $schema->components([
            TextInput::make('handle')
                ->required()
                ->maxLength(100)
                ->regex('/^[a-z][a-z0-9_]*$/')
                ->unique('fields', 'handle')
                ->rule(new ReservedFieldHandle)
                ->visibleOn('create'),
            TextInput::make('handle')
                ->disabled()
                ->dehydrated(false)
                ->visibleOn('edit'),
            Select::make('type')
                ->options(collect(FieldType::cases())->mapWithKeys(fn (FieldType $type): array => [$type->value => ucfirst($type->value)])->all())
                ->required()
                ->live()
                ->disabled($locked),
            TranslatedLabelInputs::make('label'),
            Toggle::make('translatable')
                ->default(true)
                ->disabled($locked),
            Toggle::make('multiple')
                ->visible(fn (Get $get): bool => $isType($get, FieldType::List))
                ->disabled($locked),
            Select::make('option_list_id')
                ->label('Value list')
                ->options(fn (): array => OptionList::query()->orderBy('handle')->pluck('handle', 'id')->all())
                ->visible(fn (Get $get): bool => $isType($get, FieldType::List))
                ->required(fn (Get $get): bool => $isType($get, FieldType::List))
                ->disabled($locked),
            Select::make('rules.data_type')
                ->label('Data type')
                ->placeholder('Any value')
                ->options(collect(FieldDataType::cases())->mapWithKeys(fn (FieldDataType $type): array => [$type->value => $type->value])->all())
                ->visible(fn (Get $get): bool => $isType($get, FieldType::Text)),
            TextInput::make('rules.min')
                ->numeric()->integer()->minValue(1)->maxValue(65535)
                ->visible(fn (Get $get): bool => $isType($get, FieldType::Text, FieldType::Textarea, FieldType::Richtext)),
            TextInput::make('rules.max')
                ->numeric()->integer()->minValue(1)->maxValue(65535)
                ->visible(fn (Get $get): bool => $isType($get, FieldType::Text, FieldType::Textarea, FieldType::Richtext)),
            TextInput::make('rules.exact')
                ->numeric()->integer()->minValue(1)->maxValue(65535)
                ->visible(fn (Get $get): bool => $isType($get, FieldType::Text, FieldType::Textarea, FieldType::Richtext)),
        ]);
    }
}
