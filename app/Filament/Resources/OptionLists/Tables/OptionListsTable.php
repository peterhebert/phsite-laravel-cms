<?php

declare(strict_types=1);

namespace App\Filament\Resources\OptionLists\Tables;

use App\Actions\Fields\DeleteOptionList;
use App\Exceptions\OptionListInUseException;
use App\Models\OptionList;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class OptionListsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount(['items', 'fields']))
            ->defaultSort('handle')
            ->columns([
                TextColumn::make('label')
                    ->state(fn (OptionList $record): string => $record->getTranslation('label', app()->getLocale()))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where('label', 'like', "%{$search}%")),
                TextColumn::make('handle')->fontFamily('mono')->searchable()->sortable(),
                TextColumn::make('items_count')->label('Items')->numeric(),
                TextColumn::make('fields_count')->label('Used by')->numeric(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->using(function (OptionList $record): bool {
                        try {
                            app(DeleteOptionList::class)->handle($record);
                        } catch (OptionListInUseException $e) {
                            Notification::make()->danger()->title($e->getMessage())->send();

                            return false;
                        }

                        return true;
                    }),
            ]);
    }
}
