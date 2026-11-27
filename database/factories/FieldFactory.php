<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\FieldType;
use App\Models\Field;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Field>
 */
class FieldFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $handle = fake()->unique()->lexify('field_????????');

        return [
            'handle' => $handle,
            'type' => FieldType::Text,
            'label' => ['en' => ucfirst($handle)],
            'rules' => null,
            'translatable' => true,
            'multiple' => false,
            'option_list_id' => null,
        ];
    }
}
