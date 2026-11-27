<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\OptionList;
use App\Models\OptionListItem;
use Illuminate\Database\Seeder;

class OptionListSeeder extends Seeder
{
    /**
     * Seed the demo `link_style` list (idempotent on `handle` and `(list, value)`).
     */
    public function run(): void
    {
        $list = OptionList::query()->firstOrCreate(
            ['handle' => 'link_style'],
            ['label' => ['en' => 'Link style']],
        );

        foreach (['primary', 'secondary'] as $position => $value) {
            OptionListItem::query()->firstOrCreate(
                ['option_list_id' => $list->id, 'value' => $value],
                ['label' => ['en' => ucfirst($value)], 'position' => $position + 1],
            );
        }
    }
}
