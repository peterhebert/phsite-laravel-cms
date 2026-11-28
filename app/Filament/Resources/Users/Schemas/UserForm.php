<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Schemas;

use App\Enums\Role;
use App\Filament\Support\CustomFieldSchemaBuilder;
use App\Models\Language;
use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rules\Password;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')->required()->maxLength(255),
                TextInput::make('email')->email()->required()->maxLength(255)->unique(ignoreRecord: true),
                Select::make('role')
                    ->options(Role::class)
                    ->default(Role::Editor->value)
                    ->required()
                    ->disabled(fn (?User $record): bool => $record !== null && ! Gate::allows('changeRole', $record)),
                Select::make('locale')
                    ->options(fn (): array => self::uiLocales())
                    ->placeholder('Default'),
                Select::make('timezone')
                    ->options(fn (): array => array_combine(timezone_identifiers_list(), timezone_identifiers_list()))
                    ->searchable()
                    ->default('UTC')
                    ->required(),
                Toggle::make('send_invitation')
                    ->default(true)
                    ->dehydrated(false)
                    ->visibleOn('create'),
                TextInput::make('password')
                    ->password()
                    ->revealable()
                    ->rule(Password::min(12)->letters()->numbers())
                    ->confirmed()
                    ->visibleOn('edit'),
                TextInput::make('password_confirmation')
                    ->password()
                    ->revealable()
                    ->dehydrated(false)
                    ->visibleOn('edit'),
                ...self::customFieldsSection(),
            ]);
    }

    /**
     * Assigned user fields, in their own section (spec 03 section 3.5); empty when none are assigned.
     *
     * @return list<Section>
     */
    private static function customFieldsSection(): array
    {
        $inputs = CustomFieldSchemaBuilder::for('user', null);

        return $inputs === [] ? [] : [Section::make(__('cms.fields.custom_fields'))->schema($inputs)->columnSpanFull()];
    }

    /**
     * Active languages that also ship an admin UI translation.
     *
     * @return array<string, string>
     */
    public static function uiLocales(): array
    {
        return Language::query()->active()->get()
            ->filter(fn (Language $language): bool => is_file(lang_path("{$language->code}/cms.php")))
            ->mapWithKeys(fn (Language $language): array => [$language->code => $language->name()])
            ->all();
    }
}
