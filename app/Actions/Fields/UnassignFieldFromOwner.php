<?php

declare(strict_types=1);

namespace App\Actions\Fields;

use App\Models\FieldAssignment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class UnassignFieldFromOwner
{
    public function __construct(private readonly ReorderFieldAssignments $reorder) {}

    /**
     * Removes the assignment and renumbers; stored values are never touched (they stay as inert orphans).
     */
    public function handle(FieldAssignment $assignment): void
    {
        Gate::authorize('manage-structure');

        DB::transaction(function () use ($assignment): void {
            $ownerType = $assignment->owner_type;
            $ownerId = $assignment->owner_id;

            $assignment->delete();

            $this->reorder->handle($ownerType, $ownerId === null ? null : (int) $ownerId);
        });
    }
}
