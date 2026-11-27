<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Language;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class LanguagePolicy
{
    public function viewAny(User $user): bool
    {
        return Gate::forUser($user)->allows('manage-settings');
    }

    public function view(User $user, Language $language): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Language $language): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, Language $language): bool
    {
        return $this->viewAny($user) && ! $language->is_default && ! $language->isInUse();
    }

    public function reorder(User $user): bool
    {
        return $this->viewAny($user);
    }
}
