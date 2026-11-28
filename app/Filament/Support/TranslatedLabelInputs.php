<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Models\Language;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;

/**
 * Locale tabs with one TextInput per active language, writing `{$name}.{code}` (spec 03 section 3.1).
 */
class TranslatedLabelInputs
{
    public static function make(string $name = 'label', int $max = 255): Tabs
    {
        $default = Language::defaultCode();

        $tabs = Language::query()->active()->get()->map(
            fn (Language $language): Tab => Tab::make($language->code)
                ->label($language->name())
                ->schema([
                    TextInput::make("{$name}.{$language->code}")
                        ->label(ucfirst($name))
                        ->maxLength($max)
                        ->required($language->code === $default),
                ]),
        )->all();

        return Tabs::make("{$name}_locales")->tabs($tabs)->columnSpanFull();
    }
}
