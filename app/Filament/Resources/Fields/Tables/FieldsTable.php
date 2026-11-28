<?php

declare(strict_types=1);

namespace App\Filament\Resources\Fields\Tables;

use App\Actions\Fields\DeleteField;
use App\Enums\FieldType;
use App\Exceptions\FieldInUseException;
use App\Models\Field;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class FieldsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount('assignments'))
            ->defaultSort('handle')
            ->columns([
                TextColumn::make('label')
                    ->state(fn (Field $record): string => $record->getTranslation('label', app()->getLocale())),
                TextColumn::make('handle')->fontFamily('mono')->searchable()->sortable(),
                TextColumn::make('type')->badge()->formatStateUsing(fn (FieldType $state): string => ucfirst($state->value)),
                IconColumn::make('translatable')->boolean(),
                IconColumn::make('multiple')->boolean(),
                TextColumn::make('assignments_count')->label('Assignments')->numeric(),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->options(collect(FieldType::cases())->mapWithKeys(fn (FieldType $type): array => [$type->value => ucfirst($type->value)])->all()),
                TernaryFilter::make('translatable'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->using(function (Field $record): bool {
                        try {
                            app(DeleteField::class)->handle($record);
                        } catch (FieldInUseException $e) {
                            Notification::make()->danger()->title($e->getMessage())->send();

                            return false;
                        }

                        return true;
                    }),
            ]);
    }
}
