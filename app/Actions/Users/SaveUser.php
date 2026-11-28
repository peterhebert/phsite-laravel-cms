<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Actions\Fields\SaveCustomFieldValues;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SaveUser
{
    public function __construct(private readonly SaveCustomFieldValues $customFields) {}

    /**
     * Create or update a user. `role` is only ever written here, via forceFill, after policy checks.
     *
     * @param  array{name?: string, email?: string, password?: string|null, role?: Role|string|null, locale?: string|null, timezone?: string|null, fields?: array<string, mixed>|null}  $data
     *
     * @throws AuthorizationException
     */
    public function handle(User $actor, ?User $user, array $data): User
    {
        $gate = Gate::forUser($actor);

        if ($user === null) {
            $gate->authorize('create', User::class);
        } else {
            $gate->authorize('update', $user);
        }

        return DB::transaction(function () use ($gate, $user, $data): User {
            // Serialise concurrent role changes by locking all Admin rows first.
            User::query()->where('role', Role::Admin)->lockForUpdate()->get();

            $user = $user === null ? new User : $user->fresh() ?? $user;

            $newRole = $data['role'] ?? null;
            $newRole = is_string($newRole) ? Role::from($newRole) : $newRole;

            if ($user->exists && $newRole !== null && $newRole !== $user->role) {
                $gate->authorize('changeRole', $user);
            }

            $attributes = collect($data)
                ->only(['name', 'email', 'locale', 'timezone'])
                ->all();

            if (isset($attributes['email'])) {
                $attributes['email'] = mb_strtolower((string) $attributes['email']);
            }

            $user->fill($attributes);

            if (! empty($data['password'])) {
                $user->password = $data['password'];
            }

            if (! $user->exists && empty($data['password'])) {
                $user->invited_at = now();
            }

            if ($newRole !== null) {
                $user->forceFill(['role' => $newRole]);
            }

            $user->save();

            if (array_key_exists('fields', $data)) {
                $this->customFields->handle($user, (array) $data['fields']);
            }

            return $user;
        });
    }
}
