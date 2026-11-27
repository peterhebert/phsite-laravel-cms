<?php

declare(strict_types=1);

use App\Enums\FieldType;
use App\Enums\PublicationState;
use App\Enums\PublishStatus;
use App\Enums\Role;

it('defines the Role enum values', function (): void {
    expect(Role::Admin->value)->toBe('admin')
        ->and(Role::Editor->value)->toBe('editor')
        ->and(Role::cases())->toHaveCount(2);
});

it('defines the PublishStatus enum values', function (): void {
    expect(PublishStatus::Draft->value)->toBe('draft')
        ->and(PublishStatus::Published->value)->toBe('published')
        ->and(PublishStatus::cases())->toHaveCount(2);
});

it('defines the FieldType enum values', function (): void {
    expect(collect(FieldType::cases())->map->value->all())
        ->toBe(['text', 'textarea', 'richtext', 'list', 'media', 'directory']);
});

it('defines the PublicationState enum values', function (): void {
    expect(collect(PublicationState::cases())->map->value->all())
        ->toBe(['draft', 'scheduled', 'live', 'expired']);
});

it('rejects an invalid role string', function (): void {
    Role::from('superuser');
})->throws(ValueError::class);
