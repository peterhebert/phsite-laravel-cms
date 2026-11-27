<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use Illuminate\Support\Facades\Gate;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return Gate::forUser($user)->allows('manage-users');
    }

    public function view(User $user, User $model): bool
    {
        return $this->viewAny($user) || $user->is($model);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, User $model): bool
    {
        return $this->view($user, $model);
    }

    public function changeRole(User $user, User $model): bool
    {
        return $this->viewAny($user) && ! $user->is($model) && ! $model->isLastAdmin();
    }

    public function delete(User $user, User $model): bool
    {
        return $this->viewAny($user) && ! $user->is($model) && ! $model->isLastAdmin();
    }

    public function deleteAny(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function restore(User $user, User $model): bool
    {
        return false;
    }

    public function forceDelete(User $user, User $model): bool
    {
        return false;
    }
}
