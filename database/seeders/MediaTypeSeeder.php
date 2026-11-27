<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\MediaType;
use Illuminate\Database\Seeder;

class MediaTypeSeeder extends Seeder
{
    /**
     * Seed the five media categories (idempotent on `handle`).
     */
    public function run(): void
    {
        foreach (['image', 'audio', 'video', 'text', 'application'] as $handle) {
            MediaType::query()->firstOrCreate(['handle' => $handle], [
                'label' => ['en' => ucfirst($handle)],
                'mime_prefix' => $handle,
            ]);
        }
    }
}
