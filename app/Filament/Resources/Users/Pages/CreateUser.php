<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Pages;

use App\Actions\Users\SaveUser;
use App\Actions\Users\SendUserInvitation;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $actor */
        $actor = auth()->user();
        $send = (bool) ($this->data['send_invitation'] ?? false);

        $user = app(SaveUser::class)->handle($actor, null, $data);

        if ($send && $user->password === null) {
            app(SendUserInvitation::class)->handle($user);
        }

        return $user;
    }
}
