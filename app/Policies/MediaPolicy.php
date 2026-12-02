<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Media;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Admin and Editor manage media; permanent deletion and cache clearing need `manage-structure` (spec 05 section 3.7.2).
 */
class MediaPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isEditor();
    }

    public function view(User $user, Media $media): bool
    {
        return $user->isAdmin() || $user->isEditor();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isEditor();
    }

    public function update(User $user, Media $media): bool
    {
        return $user->isAdmin() || $user->isEditor();
    }

    public function delete(User $user, Media $media): bool
    {
        return $user->isAdmin() || $user->isEditor();
    }

    public function restore(User $user, Media $media): bool
    {
        return $user->isAdmin() || $user->isEditor();
    }

    public function forceDelete(User $user, Media $media): bool
    {
        return Gate::allows('manage-structure');
    }

    public function clearCache(User $user): bool
    {
        return Gate::allows('manage-structure');
    }
}
