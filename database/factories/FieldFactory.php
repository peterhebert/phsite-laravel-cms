<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\FieldType;
use App\Models\Field;
use App\Models\OptionList;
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

    public function text(): static
    {
        return $this->state(fn (): array => ['type' => FieldType::Text]);
    }

    public function textarea(): static
    {
        return $this->state(fn (): array => ['type' => FieldType::Textarea]);
    }

    public function richtext(): static
    {
        return $this->state(fn (): array => ['type' => FieldType::Richtext]);
    }

    public function list(?OptionList $list = null, bool $multiple = false): static
    {
        return $this->state(fn (): array => [
            'type' => FieldType::List,
            'multiple' => $multiple,
            'option_list_id' => $list?->id ?? OptionList::factory(),
        ]);
    }

    public function media(): static
    {
        return $this->state(fn (): array => ['type' => FieldType::Media]);
    }

    public function directory(): static
    {
        return $this->state(fn (): array => ['type' => FieldType::Directory]);
    }

    public function neutral(): static
    {
        return $this->state(fn (): array => ['translatable' => false]);
    }

    public function translatable(): static
    {
        return $this->state(fn (): array => ['translatable' => true]);
    }
}
