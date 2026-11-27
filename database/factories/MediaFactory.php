<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Media;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Media>
 */
class MediaFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->lexify('image-????????').'.jpg';

        return [
            'media_type_id' => null,
            'disk' => 'media',
            'path' => 'uploads/'.$name,
            'directory' => 'uploads',
            'is_external' => false,
            'mime_type' => 'image/jpeg',
            'size_bytes' => 1024,
            'width' => 800,
            'height' => 600,
            'is_published' => true,
        ];
    }
}
