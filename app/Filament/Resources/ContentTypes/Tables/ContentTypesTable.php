<?php

declare(strict_types=1);

namespace App\Filament\Resources\ContentTypes\Tables;

use App\Actions\ContentTypes\DeleteContentType;
use App\Exceptions\ContentTypeRuleException;
use App\Models\ContentType;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ContentTypesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('parentType')->withCount(['contents', 'fieldAssignments']))
            ->defaultSort('handle')
            ->columns([
                TextColumn::make('label')
                    ->state(fn (ContentType $record): string => $record->getTranslation('label', app()->getLocale()))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where('label', 'like', "%{$search}%")),
                TextColumn::make('handle')->fontFamily('mono')->searchable()->sortable(),
                TextColumn::make('template')->fontFamily('mono'),
                IconColumn::make('is_index')->boolean()->label('Index'),
                IconColumn::make('has_blocks')->boolean()->label('Blocks'),
                IconColumn::make('children_in_menu')->boolean()->label('Child menu'),
                IconColumn::make('show_on_home')->boolean()->label('Home'),
                IconColumn::make('in_feed')->boolean()->label('Feed'),
                TextColumn::make('parentType.handle')->label('Parent type')->placeholder('—'),
                TextColumn::make('contents_count')->label('Contents')->numeric(),
                TextColumn::make('field_assignments_count')->label('Fields')->numeric(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->using(function (ContentType $record): bool {
                        try {
                            app(DeleteContentType::class)->handle($record);
                        } catch (ContentTypeRuleException $e) {
                            Notification::make()->danger()->title($e->getMessage())->send();

                            return false;
                        }

                        return true;
                    }),
            ]);
    }
}
