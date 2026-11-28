<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Actions\Fields\ReorderFieldAssignments;
use App\Filament\Support\FieldAssignmentsTable;
use App\Models\FieldAssignment;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

/**
 * Shared behaviour of the owner-less assignment pages (site and users).
 */
abstract class FieldAssignmentsPage extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.pages.field-assignments';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static string|UnitEnum|null $navigationGroup = 'Structure';

    /**
     * @return array{0: string, 1: int|null} [owner_type, owner_id]
     */
    abstract protected function owner(): array;

    public static function canAccess(): bool
    {
        return Gate::allows('manage-structure');
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public function mount(): void
    {
        abort_unless(Gate::allows('manage-structure'), 403);
    }

    public function table(Table $table): Table
    {
        return FieldAssignmentsTable::configure(
            $table->query(fn () => FieldAssignment::query()->with('field')->forOwner(...$this->owner())),
            fn (): array => $this->owner(),
        );
    }

    /**
     * @param  array<int, int|string>  $order
     */
    public function reorderTable(array $order, int|string|null $draggedRecordKey = null): void
    {
        [$type, $id] = $this->owner();

        app(ReorderFieldAssignments::class)->handle($type, $id, $order);
    }
}
