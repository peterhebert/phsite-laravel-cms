<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;

it('defines admin-only gates', function (): void {
    $admin = User::factory()->admin()->create();
    $editor = User::factory()->editor()->create();

    foreach (['manage-users', 'manage-settings', 'manage-structure'] as $gate) {
        expect(Gate::forUser($admin)->allows($gate))->toBeTrue()
            ->and(Gate::forUser($editor)->allows($gate))->toBeFalse();
    }

    expect(Relation::requiresMorphMap())->toBeTrue();
});

it('follows the UserPolicy matrix', function (): void {
    $a = User::factory()->admin()->create();
    $b = User::factory()->admin()->create();
    $e = User::factory()->editor()->create();

    $as = Gate::forUser($a);
    expect($as->allows('viewAny', User::class))->toBeTrue()
        ->and($as->allows('create', User::class))->toBeTrue()
        ->and($as->allows('update', $e))->toBeTrue()
        ->and($as->allows('changeRole', $e))->toBeTrue()
        ->and($as->allows('delete', $e))->toBeTrue()
        ->and($as->allows('delete', $b))->toBeTrue()
        ->and($as->allows('delete', $a))->toBeFalse()
        ->and($as->allows('changeRole', $a))->toBeFalse()
        ->and($as->allows('restore', $e))->toBeFalse()
        ->and($as->allows('forceDelete', $e))->toBeFalse();

    $es = Gate::forUser($e);
    expect($es->allows('viewAny', User::class))->toBeFalse()
        ->and($es->allows('create', User::class))->toBeFalse()
        ->and($es->allows('delete', $e))->toBeFalse()
        ->and($es->allows('update', $a))->toBeFalse()
        ->and($es->allows('view', $e))->toBeTrue()
        ->and($es->allows('update', $e))->toBeTrue();
});

it('never allows deleting or demoting the last admin', function (): void {
    $only = User::factory()->admin()->create();
    $other = User::factory()->editor()->create();

    expect(Gate::forUser($only)->allows('delete', $only))->toBeFalse()
        ->and($only->isLastAdmin())->toBeTrue()
        ->and($other->isLastAdmin())->toBeFalse();
});
