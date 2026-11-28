<?php

declare(strict_types=1);

namespace App\Actions\Fields;

use App\Models\FieldAssignment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ReorderFieldAssignments
{
    /**
     * Renumber every assignment of the owner 1..n. Listed ids come first in the given order
     * (ids of other owners are ignored), the rest follow by position then id.
     * Calling it with no ids simply normalises the owner's positions.
     *
     * @param  list<int|string>  $orderedIds
     */
    public function handle(string $ownerType, ?int $ownerId, array $orderedIds = []): void
    {
        Gate::authorize('manage-structure');
        FieldOwner::validate($ownerType, $ownerId);

        DB::transaction(function () use ($ownerType, $ownerId, $orderedIds): void {
            $assignments = FieldAssignment::query()
                ->forOwner($ownerType, $ownerId)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $ordered = collect($orderedIds)
                ->map(fn (int|string $id): int => (int) $id)
                ->unique()
                ->filter(fn (int $id): bool => $assignments->has($id))
                ->map(fn (int $id): FieldAssignment => $assignments->get($id))
                ->values();

            $rest = $assignments->reject(fn (FieldAssignment $a): bool => $ordered->contains('id', $a->id));

            $ordered->concat($rest->values())->each(function (FieldAssignment $assignment, int $index): void {
                if ($assignment->position !== $index + 1) {
                    $assignment->forceFill(['position' => $index + 1])->save();
                }
            });
        });
    }
}
