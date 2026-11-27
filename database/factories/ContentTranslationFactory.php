<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PublishStatus;
use App\Models\Content;
use App\Models\ContentTranslation;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ContentTranslation>
 */
class ContentTranslationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = fake()->unique()->sentence(3);
        $slug = Str::slug($title).'-'.fake()->unique()->numberBetween(1, 999999);

        return [
            'content_id' => Content::factory(),
            'locale' => 'en',
            'title' => $title,
            'subtitle' => null,
            'slug' => $slug,
            'path' => $slug,
            'meta_description' => null,
            'status' => PublishStatus::Draft,
            'published_at' => null,
            'expires_at' => null,
            'fields' => null,
            'content_blocks' => null,
        ];
    }

    public function published(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => PublishStatus::Published,
            'published_at' => now()->subDay(),
        ]);
    }

    public function draft(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => PublishStatus::Draft,
            'published_at' => null,
        ]);
    }

    public function scheduled(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => PublishStatus::Published,
            'published_at' => now()->addDays(7),
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => PublishStatus::Published,
            'published_at' => now()->subDays(14),
            'expires_at' => now()->subDay(),
        ]);
    }
}
