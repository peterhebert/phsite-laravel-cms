<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            LanguageSeeder::class,
            SiteSettingsSeeder::class,
            ContentTypeSeeder::class,
            MediaTypeSeeder::class,
            OptionListSeeder::class,
            FieldSeeder::class,
            AdminUserSeeder::class,
        ]);

        if (app()->isLocal() || app()->runningUnitTests()) {
            $this->call(DemoContentSeeder::class);
        }
    }
}
