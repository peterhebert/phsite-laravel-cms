<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Actions\Fields\ReorderFieldAssignments;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * Reusable on ContentTypeResource and MediaTypeResource (spec 03 section 3.3).
 */
class FieldAssignmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'fieldAssignments';

    protected static ?string $title = 'Custom fields';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return Gate::allows('manage-structure');
    }

    public function table(Table $table): Table
    {
        return FieldAssignmentsTable::configure($table, fn (): array => $this->owner());
    }

    /**
     * @param  array<int, int|string>  $order
     */
    public function reorderTable(array $order, int|string|null $draggedRecordKey = null): void
    {
        [$type, $id] = $this->owner();

        app(ReorderFieldAssignments::class)->handle($type, $id, $order);
    }

    /**
     * @return array{0: string, 1: int|null}
     */
    private function owner(): array
    {
        $record = $this->getOwnerRecord();

        return [$record->getMorphClass(), (int) $record->getKey()];
    }
}
