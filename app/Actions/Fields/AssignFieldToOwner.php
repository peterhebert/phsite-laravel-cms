<?php

declare(strict_types=1);

namespace App\Actions\Fields;

use App\Models\Field;
use App\Models\FieldAssignment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class AssignFieldToOwner
{
    public function __construct(private readonly ReorderFieldAssignments $reorder) {}

    /**
     * Idempotent on (field, owner_type, owner_id): re-assigning only updates `required`.
     *
     * @throws ValidationException
     */
    public function handle(Field $field, string $ownerType, ?int $ownerId, bool $required = false): FieldAssignment
    {
        Gate::authorize('manage-structure');
        FieldOwner::validate($ownerType, $ownerId);

        return DB::transaction(function () use ($field, $ownerType, $ownerId, $required): FieldAssignment {
            $assignment = FieldAssignment::query()->firstOrNew([
                'field_id' => $field->id,
                'owner_type' => $ownerType,
                'owner_id' => $ownerId,
            ]);

            $assignment->required = $required;

            if (! $assignment->exists) {
                $assignment->position = (int) FieldAssignment::query()
                    ->where('owner_type', $ownerType)
                    ->where('owner_id', $ownerId)
                    ->max('position') + 1;
            }

            $assignment->save();

            $this->reorder->handle($ownerType, $ownerId);

            return $assignment->refresh();
        });
    }
}
