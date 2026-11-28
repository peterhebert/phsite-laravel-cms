<?php

declare(strict_types=1);

namespace App\Filament\Resources\Tags\Schemas;

use App\Filament\Support\TranslatedLabelInputs;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class TagForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('slug')
                ->required()
                ->maxLength(100)
                ->alphaDash()
                ->rule('lowercase')
                ->unique('tags', 'slug')
                ->helperText('Public URL part (/tag/slug). It cannot be changed later.')
                ->visibleOn('create'),
            TextInput::make('slug')
                ->disabled()
                ->dehydrated(false)
                ->visibleOn('edit'),
            TranslatedLabelInputs::make('name', 100),
        ]);
    }
}
