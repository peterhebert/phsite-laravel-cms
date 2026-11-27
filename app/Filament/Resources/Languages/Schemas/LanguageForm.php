<?php

declare(strict_types=1);

namespace App\Filament\Resources\Languages\Schemas;

use App\Models\Language;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Symfony\Component\Intl\Languages;

class LanguageForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('code')
                    ->options(fn (): array => self::availableCodes())
                    ->searchable()
                    ->required()
                    ->visibleOn('create'),
                TextInput::make('code')
                    ->disabled()
                    ->dehydrated(false)
                    ->visibleOn('edit'),
                Toggle::make('is_active')
                    ->default(true),
                TextInput::make('position')
                    ->numeric()
                    ->minValue(1)
                    ->visibleOn('edit'),
            ]);
    }

    /**
     * Alpha-2 language names in the admin locale, minus stored and reserved codes.
     *
     * @return array<string, string>
     */
    public static function availableCodes(): array
    {
        $taken = array_merge(
            Language::query()->pluck('code')->all(),
            (array) config('cms.reserved_slugs', []),
        );

        $names = array_filter(
            Languages::getNames(app()->getLocale()),
            fn (string $name, string $code): bool => strlen($code) === 2 && ! in_array($code, $taken, true),
            ARRAY_FILTER_USE_BOTH,
        );

        asort($names);

        return $names;
    }
}
