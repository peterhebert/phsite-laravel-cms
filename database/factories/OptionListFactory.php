<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\OptionList;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OptionList>
 */
class OptionListFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $handle = fake()->unique()->lexify('list_????????');

        return [
            'handle' => $handle,
            'label' => ['en' => ucfirst($handle)],
        ];
    }
}
