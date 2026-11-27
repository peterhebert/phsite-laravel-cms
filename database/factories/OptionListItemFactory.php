<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\OptionList;
use App\Models\OptionListItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OptionListItem>
 */
class OptionListItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $value = fake()->unique()->lexify('item_????????');

        return [
            'option_list_id' => OptionList::factory(),
            'value' => $value,
            'label' => ['en' => ucfirst($value)],
            'position' => 0,
        ];
    }
}
