<?php

declare(strict_types=1);

namespace App\Actions\Fields;

use App\Models\FieldAssignment;
use Illuminate\Support\Facades\Gate;

class UpdateFieldAssignment
{
    public function handle(FieldAssignment $assignment, bool $required): FieldAssignment
    {
        Gate::authorize('manage-structure');

        $assignment->forceFill(['required' => $required])->save();

        return $assignment;
    }
}
