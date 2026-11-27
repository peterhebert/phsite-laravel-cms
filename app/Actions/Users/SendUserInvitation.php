<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Models\User;
use App\Notifications\UserInvitation;
use DomainException;
use Illuminate\Support\Facades\Password;

class SendUserInvitation
{
    /**
     * Sends a set-your-password link through the password broker. Only for users without a password.
     */
    public function handle(User $user): void
    {
        if ($user->password !== null) {
            throw new DomainException(__('cms.exceptions.user_has_password'));
        }

        $token = Password::broker()->createToken($user);

        $user->notify(new UserInvitation($token));
        $user->forceFill(['invited_at' => now()])->save();
    }
}
