<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class AdminUserSeeder extends Seeder
{
    /**
     * Seed the first Admin from `config('cms.admin')`.
     *
     * Skips when any Admin already exists. When the password is unset it throws
     * in production and skips (with a notice) elsewhere.
     */
    public function run(): void
    {
        if (User::query()->where('role', Role::Admin->value)->exists()) {
            return;
        }

        $name = config('cms.admin.name');
        $email = config('cms.admin.email');
        $password = config('cms.admin.password');

        if (blank($password) || blank($email)) {
            if (app()->environment('production')) {
                throw new RuntimeException('ADMIN_EMAIL and ADMIN_PASSWORD must be set to seed the first admin in production.');
            }

            $this->command?->warn('AdminUserSeeder skipped: set ADMIN_EMAIL and ADMIN_PASSWORD to create the first admin.');

            return;
        }

        $admin = new User([
            'name' => is_string($name) && $name !== '' ? $name : 'Admin',
            'email' => (string) $email,
            'password' => (string) $password,
            'locale' => config('app.locale'),
        ]);
        $admin->role = Role::Admin;
        $admin->email_verified_at = now();
        $admin->save();
    }
}
