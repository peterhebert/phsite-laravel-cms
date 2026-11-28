<?php

declare(strict_types=1);

namespace App\Actions\Fields;

use App\Exceptions\FieldInUseException;
use App\Models\Field;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DeleteField
{
    /**
     * Blocked while any assignment exists. Stored JSON values become inert orphans.
     *
     * @throws FieldInUseException
     */
    public function handle(Field $field): void
    {
        Gate::authorize('manage-structure');

        DB::transaction(function () use ($field): void {
            if ($field->assignments()->exists()) {
                throw new FieldInUseException;
            }

            $field->delete();
        });
    }
}
