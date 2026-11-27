<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\MediaType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MediaType>
 */
class MediaTypeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $handle = fake()->unique()->lexify('media_????????');

        return [
            'handle' => $handle,
            'label' => ['en' => ucfirst($handle)],
            'mime_prefix' => $handle,
        ];
    }
}
