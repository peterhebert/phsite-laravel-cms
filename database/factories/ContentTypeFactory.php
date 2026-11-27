<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ContentType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContentType>
 */
class ContentTypeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $handle = fake()->unique()->lexify('type_????????');

        return [
            'handle' => $handle,
            'label' => ['en' => ucfirst($handle)],
            'template' => 'content.'.$handle,
            'is_index' => false,
            'parent_type_id' => null,
            'show_on_home' => true,
            'in_feed' => true,
            'children_in_menu' => true,
            'has_blocks' => false,
        ];
    }
}
