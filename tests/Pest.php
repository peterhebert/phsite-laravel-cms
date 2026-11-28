<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');
pest()->extend(TestCase::class)->in('Unit');

/**
 * Assign a field to an owner (a model, or an owner alias plus id) and return the assignment.
 */
function assignCustomField(
    App\Models\Field $field,
    Illuminate\Database\Eloquent\Model|string $owner,
    ?int $ownerId = null,
    bool $required = false,
    int $position = 1,
): App\Models\FieldAssignment {
    return App\Models\FieldAssignment::factory()
        ->forOwner($owner, $ownerId)
        ->create(['field_id' => $field->id, 'required' => $required, 'position' => $position]);
}
