<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Content;
use App\Models\ContentType;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Content>
 */
class ContentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'content_type_id' => ContentType::factory(),
            'parent_id' => null,
            'user_id' => User::factory(),
            'position' => 0,
            'show_in_nav' => true,
            'fields' => null,
        ];
    }
}
