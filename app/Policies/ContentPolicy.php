<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Content;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Admin and Editor manage content; permanent deletion needs `manage-structure` (spec 04 section 4.5).
 */
class ContentPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Content $content): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Content $content): bool
    {
        return true;
    }

    public function delete(User $user, Content $content): bool
    {
        return true;
    }

    public function restore(User $user, Content $content): bool
    {
        return true;
    }

    public function reorder(User $user): bool
    {
        return true;
    }

    public function forceDelete(User $user, Content $content): bool
    {
        return Gate::forUser($user)->allows('manage-structure');
    }
}
