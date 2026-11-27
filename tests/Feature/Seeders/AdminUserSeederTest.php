<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\LanguageSeeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;

it('seeds an admin from configuration with a hashed password and never a second one', function (): void {
    config()->set('cms.admin', ['name' => 'Root', 'email' => 'root@example.com', 'password' => 'secret-pass']);
    $this->seed([LanguageSeeder::class, AdminUserSeeder::class]);

    $admin = User::query()->where('email', 'root@example.com')->first();

    expect($admin->role)->toBe(Role::Admin)
        ->and(Hash::check('secret-pass', $admin->password))->toBeTrue();

    config()->set('cms.admin', ['name' => 'Other', 'email' => 'other@example.com', 'password' => 'another-pass']);
    $this->seed(AdminUserSeeder::class);

    expect(User::query()->where('role', Role::Admin->value)->count())->toBe(1);
});

it('skips admin seeding outside production when no password is configured', function (): void {
    config()->set('cms.admin', ['name' => 'Admin', 'email' => null, 'password' => null]);

    $this->seed([LanguageSeeder::class, AdminUserSeeder::class]);

    expect(User::query()->count())->toBe(0);
});

it('throws in production when the admin password is unset and no admin exists', function (): void {
    config()->set('cms.admin', ['name' => 'Admin', 'email' => 'a@example.com', 'password' => null]);
    app()->detectEnvironment(fn (): string => 'production');

    // db:seed itself refuses to run non-interactively in production, so call the seeder directly.
    (new AdminUserSeeder)->run();
})->throws(RuntimeException::class);

it('does not throw in production when an admin already exists', function (): void {
    config()->set('cms.admin', ['name' => 'Admin', 'email' => 'a@example.com', 'password' => null]);
    User::factory()->admin()->create();
    app()->detectEnvironment(fn (): string => 'production');

    (new AdminUserSeeder)->run();

    expect(User::query()->count())->toBe(1);
});

it('has no legacy references in migrations, seeders or app code', function (): void {
    $legacy = ['phsite_', 'c_titles', 'c_metadata', 's_users'];

    foreach (['database/migrations', 'database/seeders', 'app'] as $directory) {
        foreach (File::allFiles(base_path($directory)) as $file) {
            foreach ($legacy as $needle) {
                expect(str_contains($file->getContents(), $needle))->toBeFalse("{$file->getPathname()} references {$needle}");
            }
        }
    }
});
