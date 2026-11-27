<?php

declare(strict_types=1);

use App\Models\Language;
use App\Models\User;
use Filament\Panel;

beforeEach(function (): void {
    Language::factory()->create(['code' => 'en', 'is_default' => true]);
});

it('allows admins and editors into the admin panel', function (): void {
    $panel = Panel::make()->id('admin');

    expect(User::factory()->admin()->make()->canAccessPanel($panel))->toBeTrue()
        ->and(User::factory()->editor()->make()->canAccessPanel($panel))->toBeTrue()
        ->and(User::factory()->admin()->make()->canAccessPanel(Panel::make()->id('other')))->toBeFalse();
});

it('serves the login page and password reset request page', function (): void {
    $this->get('/admin/login')->assertOk();
    $this->get('/admin/password-reset/request')->assertOk();
});

it('redirects guests to the login page and the named login route too', function (): void {
    $this->get('/admin')->assertRedirect('/admin/login');
    $this->get('/login')->assertRedirect('/admin/login');
});

it('lets admins and editors reach the dashboard and their profile', function (): void {
    foreach ([User::factory()->admin()->create(), User::factory()->editor()->create()] as $user) {
        $this->actingAs($user)->get('/admin')->assertOk();
        $this->actingAs($user)->get('/admin/profile')->assertOk();
    }
});

it('denies panel access to users without a valid role', function (): void {
    $user = User::factory()->make();
    $user->role = null;

    expect($user->canAccessPanel(Panel::make()->id('admin')))->toBeFalse();
});
