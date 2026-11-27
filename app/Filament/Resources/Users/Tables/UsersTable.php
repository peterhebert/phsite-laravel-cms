<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Tables;

use App\Actions\Users\DeleteUser;
use App\Actions\Users\SendUserInvitation;
use App\Enums\Role;
use App\Exceptions\UserHasContentException;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('email')->searchable(),
                TextColumn::make('role')->badge()->color(fn (Role $state): string => $state === Role::Admin ? 'danger' : 'gray'),
                TextColumn::make('locale'),
                TextColumn::make('status')
                    ->state(fn (User $record): string => $record->invited_at !== null && $record->password === null ? 'Invited' : 'Active')
                    ->badge(),
                TextColumn::make('created_at')->dateTime()->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('role')->options(Role::class),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('resendInvitation')
                    ->label('Resend invitation')
                    ->visible(fn (User $record): bool => $record->password === null)
                    ->action(function (User $record): void {
                        app(SendUserInvitation::class)->handle($record);
                        Notification::make()->success()->title('Invitation sent.')->send();
                    }),
                DeleteAction::make()
                    ->visible(fn (User $record): bool => Gate::allows('delete', $record))
                    ->schema([
                        Select::make('reassign_to')
                            ->label('Reassign authored content to')
                            ->options(fn (User $record): array => User::query()->whereKeyNot($record->getKey())->orderBy('name')->pluck('name', 'id')->all()),
                    ])
                    ->using(function (User $record, array $data): bool {
                        self::delete($record, $data['reassign_to'] ?? null);

                        return true;
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('delete')
                        ->label('Delete selected')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->action(function (Collection $records): void {
                            $blocked = [];

                            foreach ($records as $record) {
                                try {
                                    self::delete($record, null);
                                } catch (AuthorizationException|UserHasContentException) {
                                    $blocked[] = $record->name;
                                }
                            }

                            if ($blocked !== []) {
                                Notification::make()->warning()->title('Some users could not be deleted')->body(implode(', ', $blocked))->send();
                            }
                        }),
                ]),
            ]);
    }

    private static function delete(User $record, int|string|null $reassignTo): void
    {
        /** @var User $actor */
        $actor = auth()->user();

        app(DeleteUser::class)->handle($actor, $record, $reassignTo ? User::query()->find($reassignTo) : null);
    }
}
