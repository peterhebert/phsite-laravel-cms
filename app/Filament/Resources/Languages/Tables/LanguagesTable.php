<?php

declare(strict_types=1);

namespace App\Filament\Resources\Languages\Tables;

use App\Actions\Languages\DeleteLanguage;
use App\Actions\Languages\SaveLanguage;
use App\Actions\Languages\SetDefaultLanguage;
use App\Exceptions\InactiveLanguageException;
use App\Exceptions\LanguageInUseException;
use App\Models\Language;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

class LanguagesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('position')
            ->reorderable('position')
            ->columns([
                TextColumn::make('name')
                    ->state(fn (Language $record): string => $record->name()),
                TextColumn::make('native_name')
                    ->state(fn (Language $record): string => $record->nativeName()),
                TextColumn::make('code')
                    ->badge()
                    ->searchable(),
                IconColumn::make('is_default')
                    ->boolean(),
                ToggleColumn::make('is_active')
                    ->disabled(fn (Language $record): bool => $record->is_default || $record->isInUse())
                    ->tooltip(fn (Language $record): ?string => $record->is_default || $record->isInUse() ? __('cms.languages.locked') : null)
                    ->updateStateUsing(function (Language $record, bool $state): bool {
                        try {
                            app(SaveLanguage::class)->handle($record, ['is_active' => $state]);
                        } catch (LanguageInUseException $e) {
                            Notification::make()->danger()->title($e->getMessage())->send();
                        }

                        return $record->fresh()->is_active;
                    }),
                TextColumn::make('position')
                    ->numeric()
                    ->sortable(),
            ])
            ->recordActions([
                Action::make('makeDefault')
                    ->label(__('cms.languages.make_default'))
                    ->requiresConfirmation()
                    ->visible(fn (Language $record): bool => ! $record->is_default)
                    ->action(function (Language $record): void {
                        try {
                            app(SetDefaultLanguage::class)->handle($record);
                        } catch (InactiveLanguageException $e) {
                            Notification::make()->danger()->title($e->getMessage())->send();
                        }
                    }),
                EditAction::make(),
                DeleteAction::make()
                    ->hidden(fn (Language $record): bool => $record->is_default || $record->isInUse())
                    ->using(function (Language $record): bool {
                        try {
                            app(DeleteLanguage::class)->handle($record);
                        } catch (LanguageInUseException $e) {
                            Notification::make()->danger()->title($e->getMessage())->send();

                            return false;
                        }

                        return true;
                    }),
            ]);
    }
}
