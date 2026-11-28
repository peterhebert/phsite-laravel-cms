<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Actions\Fields\AssignFieldToOwner;
use App\Actions\Fields\UnassignFieldFromOwner;
use App\Actions\Fields\UpdateFieldAssignment;
use App\Enums\FieldType;
use App\Models\Field;
use App\Models\FieldAssignment;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

/**
 * The one table definition shared by every field-assignment screen (spec 03 section 3.3).
 */
class FieldAssignmentsTable
{
    /**
     * @param  Closure(): array{0: string, 1: int|null}  $owner  returns [owner_type, owner_id]
     */
    public static function configure(Table $table, Closure $owner): Table
    {
        return $table
            ->defaultSort('position')
            ->reorderable('position')
            ->paginated(false)
            ->columns([
                TextColumn::make('position')->numeric(),
                TextColumn::make('field.label')
                    ->label('Label')
                    ->state(fn (FieldAssignment $record): string => $record->field->getTranslation('label', app()->getLocale())),
                TextColumn::make('field.handle')->label('Handle')->fontFamily('mono'),
                TextColumn::make('field.type')
                    ->label('Type')
                    ->badge()
                    ->formatStateUsing(fn (FieldType $state): string => ucfirst($state->value)),
                IconColumn::make('field.translatable')->label('Translatable')->boolean(),
                ToggleColumn::make('required')
                    ->updateStateUsing(function (FieldAssignment $record, bool $state): bool {
                        return app(UpdateFieldAssignment::class)->handle($record, $state)->required;
                    }),
            ])
            ->headerActions([
                Action::make('assign')
                    ->label('Assign field')
                    ->schema([
                        Select::make('field_id')
                            ->label('Field')
                            ->options(fn (): array => self::unassignedFields($owner()))
                            ->searchable()
                            ->required(),
                        Toggle::make('required'),
                    ])
                    ->action(function (array $data) use ($owner): void {
                        [$type, $id] = $owner();

                        app(AssignFieldToOwner::class)->handle(
                            Field::query()->findOrFail($data['field_id']),
                            $type,
                            $id,
                            (bool) ($data['required'] ?? false),
                        );
                    }),
            ])
            ->recordActions([
                Action::make('remove')
                    ->label('Remove')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('Values already stored on records stay in the database as inert orphans and come back if the field is assigned again.')
                    ->action(fn (FieldAssignment $record) => app(UnassignFieldFromOwner::class)->handle($record)),
            ]);
    }

    /**
     * @param  array{0: string, 1: int|null}  $owner
     * @return array<int, string>
     */
    private static function unassignedFields(array $owner): array
    {
        $assigned = FieldAssignment::query()
            ->where('owner_type', $owner[0])
            ->where('owner_id', $owner[1])
            ->pluck('field_id');

        return Field::query()
            ->whereNotIn('id', $assigned)
            ->orderBy('handle')
            ->get()
            ->mapWithKeys(fn (Field $field): array => [$field->id => $field->handle.' — '.$field->getTranslation('label', app()->getLocale())])
            ->all();
    }
}
