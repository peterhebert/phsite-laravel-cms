<?php

declare(strict_types=1);

namespace App\Filament\Resources\Tags\Tables;

use App\Actions\Tags\DeleteTag;
use App\Models\Language;
use App\Models\Tag;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TagsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount('contents'))
            ->defaultSort('slug')
            ->columns([
                TextColumn::make('name')
                    ->state(fn (Tag $record): string => (string) ($record->getTranslation('name', app()->getLocale(), false)
                        ?: $record->getTranslation('name', Language::defaultCode(), false)
                        ?: $record->slug)),
                TextColumn::make('slug')->fontFamily('mono')->searchable()->sortable(),
                TextColumn::make('contents_count')->label('Contents')->numeric(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->modalDescription(fn (Tag $record): string => __('cms.tags.delete_confirmation', ['count' => $record->contents()->count()]))
                    ->using(function (Tag $record): bool {
                        app(DeleteTag::class)->handle($record);

                        return true;
                    }),
            ]);
    }
}
