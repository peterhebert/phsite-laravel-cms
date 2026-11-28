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

    public function required(): static
    {
        return $this->state(fn (): array => ['required' => true]);
    }

    public function forOwner(Model|string $owner, ?int $ownerId = null): static
    {
        return $this->state(fn (): array => $owner instanceof Model
            ? ['owner_type' => $owner->getMorphClass(), 'owner_id' => $owner->getKey()]
            : ['owner_type' => $owner, 'owner_id' => $ownerId]);
    }
}
