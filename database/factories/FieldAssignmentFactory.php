<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ContentType;
use App\Models\Field;
use App\Models\FieldAssignment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends Factory<FieldAssignment>
 */
class FieldAssignmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'field_id' => Field::factory(),
            'owner_type' => 'content_type',
            'owner_id' => ContentType::factory(),
            'required' => false,
            'position' => 0,
        ];
    }

    public function forOwner(Model $owner): static
    {
        return $this->state(fn (array $attributes): array => [
            'owner_type' => $owner->getMorphClass(),
            'owner_id' => $owner->getKey(),
        ]);
    }
}
