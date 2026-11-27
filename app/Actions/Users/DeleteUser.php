<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Enums\Role;
use App\Exceptions\UserHasContentException;
use App\Models\Content;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DeleteUser
{
    /**
     * @throws AuthorizationException
     * @throws UserHasContentException
     */
    public function handle(User $actor, User $user, ?User $reassignTo = null): void
    {
        DB::transaction(function () use ($actor, $user, $reassignTo): void {
            User::query()->where('role', Role::Admin)->lockForUpdate()->get();

            $user = $user->fresh() ?? $user;

            Gate::forUser($actor)->authorize('delete', $user);

            $authored = Content::withTrashed()->where('user_id', $user->id);

            if ($authored->exists()) {
                if ($reassignTo === null || $reassignTo->is($user)) {
                    throw new UserHasContentException;
                }

                $authored->update(['user_id' => $reassignTo->id]);
            }

            $user->delete();
        });
    }
}
