<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\UserResource;
use App\Models\Language;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function (): void {
    Language::factory()->create(['code' => 'en', 'is_default' => true, 'position' => 1]);
});

it('forbids editors and allows admins', function (): void {
    $this->actingAs(User::factory()->editor()->create())->get(UserResource::getUrl('index'))->assertForbidden();
    $this->actingAs(User::factory()->admin()->create())->get(UserResource::getUrl('index'))->assertOk();
});

it('hides navigation from editors', function (): void {
    $this->actingAs(User::factory()->editor()->create());
    expect(UserResource::shouldRegisterNavigation())->toBeFalse();
});

it('creates an invited user without a password', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(CreateUser::class)
        ->fillForm(['name' => 'Ina Vited', 'email' => 'Ina@Example.com', 'role' => Role::Editor->value, 'timezone' => 'UTC'])
        ->call('create')
        ->assertHasNoFormErrors();

    $user = User::query()->where('email', 'ina@example.com')->firstOrFail();
    expect($user->password)->toBeNull()->and($user->invited_at)->not->toBeNull()->and($user->role)->toBe(Role::Editor);
});

it('validates unique email and required fields', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(CreateUser::class)
        ->fillForm(['name' => '', 'email' => $admin->email, 'role' => Role::Editor->value])
        ->call('create')
        ->assertHasFormErrors(['name' => 'required', 'email' => 'unique']);
});

it('hashes a new password on edit and enforces the password policy', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $editor = User::factory()->editor()->create();

    Livewire::test(EditUser::class, ['record' => $editor->getKey()])
        ->fillForm(['password' => 'short', 'password_confirmation' => 'short'])
        ->call('save')
        ->assertHasFormErrors(['password']);

    Livewire::test(EditUser::class, ['record' => $editor->getKey()])
        ->fillForm(['password' => 'a-strong-pass-12', 'password_confirmation' => 'a-strong-pass-12'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Hash::check('a-strong-pass-12', $editor->fresh()->password))->toBeTrue();
});

it('disables the role select for yourself and ignores a tampered role', function (): void {
    $a = User::factory()->admin()->create();
    User::factory()->admin()->create();
    $this->actingAs($a);

    Livewire::test(EditUser::class, ['record' => $a->getKey()])
        ->assertFormFieldDisabled('role')
        ->fillForm(['role' => Role::Editor->value])
        ->call('save');

    expect($a->fresh()->role)->toBe(Role::Admin);
});

it('lets an admin demote another admin but not the last one', function (): void {
    $a = User::factory()->admin()->create();
    $b = User::factory()->admin()->create();
    $this->actingAs($a);

    Livewire::test(EditUser::class, ['record' => $b->getKey()])
        ->assertFormFieldEnabled('role')
        ->fillForm(['role' => Role::Editor->value])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($b->fresh()->role)->toBe(Role::Editor);

    Livewire::test(EditUser::class, ['record' => $a->getKey()])->assertFormFieldDisabled('role');
});

it('hides delete for self and the last admin, shows it for others', function (): void {
    $a = User::factory()->admin()->create();
    $e = User::factory()->editor()->create();
    $this->actingAs($a);

    Livewire::test(ListUsers::class)
        ->assertTableActionHidden('delete', $a)
        ->assertTableActionVisible('delete', $e)
        ->callTableAction('delete', $e, ['reassign_to' => $a->id]);

    expect(User::query()->find($e->id))->toBeNull();
});

it('reports blocked rows on bulk delete without deleting them', function (): void {
    $a = User::factory()->admin()->create();
    $e = User::factory()->editor()->create();
    $this->actingAs($a);

    Livewire::test(ListUsers::class)
        ->callTableBulkAction('delete', [$a, $e])
        ->assertNotified();

    expect(User::query()->find($a->id))->not->toBeNull()
        ->and(User::query()->find($e->id))->toBeNull();
});

it('shows invited status and resends invitations only for users without a password', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $invited = User::factory()->create(['password' => null, 'invited_at' => now()]);
    $active = User::factory()->editor()->create();

    Livewire::test(ListUsers::class)
        ->assertTableActionVisible('resendInvitation', $invited)
        ->assertTableActionHidden('resendInvitation', $active);
});
