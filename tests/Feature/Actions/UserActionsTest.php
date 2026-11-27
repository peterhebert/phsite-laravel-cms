<?php

declare(strict_types=1);

use App\Actions\Users\DeleteUser;
use App\Actions\Users\SaveUser;
use App\Actions\Users\SendUserInvitation;
use App\Enums\Role;
use App\Exceptions\UserHasContentException;
use App\Models\Content;
use App\Models\Language;
use App\Models\User;
use App\Notifications\UserInvitation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

beforeEach(function (): void {
    Language::factory()->create(['code' => 'en', 'is_default' => true]);
});

it('creates a user with a hashed password and forced role', function (): void {
    $admin = User::factory()->admin()->create();

    $user = app(SaveUser::class)->handle($admin, null, [
        'name' => 'New Person',
        'email' => 'NEW@Example.com',
        'password' => 'a-long-password-123',
        'role' => Role::Editor,
        'timezone' => 'UTC',
    ]);

    expect($user->email)->toBe('new@example.com')
        ->and($user->role)->toBe(Role::Editor)
        ->and($user->password)->not->toBe('a-long-password-123');
});

it('creates an invited user without a password', function (): void {
    $admin = User::factory()->admin()->create();

    $user = app(SaveUser::class)->handle($admin, null, [
        'name' => 'Invitee',
        'email' => 'invitee@example.com',
        'role' => Role::Editor,
    ]);

    expect($user->password)->toBeNull()->and($user->invited_at)->not->toBeNull();
});

it('refuses non-admins creating users', function (): void {
    $editor = User::factory()->editor()->create();

    app(SaveUser::class)->handle($editor, null, ['name' => 'X', 'email' => 'x@example.com', 'role' => Role::Admin]);
})->throws(AuthorizationException::class);

it('rejects demoting the last admin', function (): void {
    $only = User::factory()->admin()->create();

    expect(fn () => app(SaveUser::class)->handle($only, $only, ['role' => Role::Editor]))
        ->toThrow(AuthorizationException::class)
        ->and($only->fresh()->role)->toBe(Role::Admin);
});

it('rejects self role change but allows demoting another admin', function (): void {
    $a = User::factory()->admin()->create();
    $b = User::factory()->admin()->create();

    expect(fn () => app(SaveUser::class)->handle($a, $a, ['role' => Role::Editor]))
        ->toThrow(AuthorizationException::class);

    app(SaveUser::class)->handle($a, $b, ['role' => Role::Editor]);

    expect($b->fresh()->role)->toBe(Role::Editor)
        ->and(User::query()->where('role', Role::Admin)->count())->toBe(1);
});

it('rejects sequential demotions leaving no admin', function (): void {
    $a = User::factory()->admin()->create();
    $b = User::factory()->admin()->create();

    app(SaveUser::class)->handle($a, $b, ['role' => Role::Editor]);

    expect(fn () => app(SaveUser::class)->handle($b->fresh(), $a, ['role' => Role::Editor]))
        ->toThrow(AuthorizationException::class);
});

it('lets a user edit themselves without changing role and ignores unchanged role', function (): void {
    $editor = User::factory()->editor()->create();

    app(SaveUser::class)->handle($editor, $editor, ['name' => 'Renamed', 'role' => Role::Editor]);

    expect($editor->fresh()->name)->toBe('Renamed')->and($editor->fresh()->role)->toBe(Role::Editor);
});

it('blocks an editor from promoting themselves', function (): void {
    $editor = User::factory()->editor()->create();

    expect(fn () => app(SaveUser::class)->handle($editor, $editor, ['role' => Role::Admin]))
        ->toThrow(AuthorizationException::class)
        ->and($editor->fresh()->role)->toBe(Role::Editor);
});

it('rejects deleting the last admin and self, allows deleting another user', function (): void {
    $a = User::factory()->admin()->create();
    $b = User::factory()->admin()->create();

    expect(fn () => app(DeleteUser::class)->handle($a, $a))->toThrow(AuthorizationException::class);

    app(DeleteUser::class)->handle($a, $b);
    expect(User::query()->find($b->id))->toBeNull();

    $c = User::factory()->admin()->create();
    expect(fn () => app(DeleteUser::class)->handle($c, $a))->not->toThrow(AuthorizationException::class);
});

it('refuses to delete the last admin', function (): void {
    $only = User::factory()->admin()->create();
    $editor = User::factory()->editor()->create();

    expect(fn () => app(DeleteUser::class)->handle($editor, $only))->toThrow(AuthorizationException::class)
        ->and(User::query()->find($only->id))->not->toBeNull();
});

it('requires a reassign target for authors of content', function (): void {
    $admin = User::factory()->admin()->create();
    $author = User::factory()->editor()->create();
    $heir = User::factory()->editor()->create();
    Content::factory()->create(['user_id' => $author->id]);

    expect(fn () => app(DeleteUser::class)->handle($admin, $author))->toThrow(UserHasContentException::class);

    app(DeleteUser::class)->handle($admin, $author, $heir);

    expect(User::query()->find($author->id))->toBeNull()
        ->and(Content::query()->where('user_id', $heir->id)->count())->toBe(1);
});

it('sends an invitation that lets the user set a password', function (): void {
    Notification::fake();
    $user = User::factory()->create(['password' => null, 'invited_at' => null]);

    app(SendUserInvitation::class)->handle($user);

    Notification::assertSentTo($user, UserInvitation::class, function (UserInvitation $notification) use ($user): bool {
        return Password::broker()->tokenExists($user, $notification->token);
    });
    expect($user->fresh()->invited_at)->not->toBeNull();
});

it('refuses to invite a user who already has a password', function (): void {
    app(SendUserInvitation::class)->handle(User::factory()->create());
})->throws(DomainException::class);
