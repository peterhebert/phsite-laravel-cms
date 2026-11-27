<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Language;
use Illuminate\Database\Seeder;

class LanguageSeeder extends Seeder
{
    /**
     * Seed the default language from `config('app.locale')`. Idempotent on `code`;
     * an existing row (and any edits to it) is left untouched.
     */
    public function run(): void
    {
        Language::query()->firstOrCreate(
            ['code' => (string) config('app.locale')],
            ['is_default' => true, 'is_active' => true, 'position' => 1],
        );
    }
}
