<?php

declare(strict_types=1);

use App\Actions\Fields\AssignFieldToOwner;
use App\Actions\Fields\ReorderFieldAssignments;
use App\Actions\Fields\UnassignFieldFromOwner;
use App\Actions\Fields\UpdateFieldAssignment;
use App\Models\Content;
use App\Models\ContentType;
use App\Models\Field;
use App\Models\FieldAssignment;
use App\Models\Language;
use App\Models\MediaType;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    Language::factory()->create(['code' => 'en', 'is_default' => true, 'position' => 1]);
    $this->actingAs(User::factory()->admin()->create());
});

it('assigns to all four owner kinds', function (): void {
    $type = ContentType::factory()->create();
    $mediaType = MediaType::factory()->create();
    $action = app(AssignFieldToOwner::class);

    $rows = [
        $action->handle(Field::factory()->create(), 'content_type', $type->id),
        $action->handle(Field::factory()->create(), 'media_type', $mediaType->id),
        $action->handle(Field::factory()->create(), 'site', 1),
        $action->handle(Field::factory()->create(), 'user', null),
    ];

    expect(collect($rows)->map->owner_type->all())->toBe(['content_type', 'media_type', 'site', 'user'])
        ->and(collect($rows)->map->owner_id->all())->toBe([$type->id, $mediaType->id, 1, null])
        ->and(collect($rows)->map->position->unique()->values()->all())->toBe([1]);
});

it('appends new assignments after the existing ones', function (): void {
    $action = app(AssignFieldToOwner::class);

    $a = $action->handle(Field::factory()->create(), 'user', null);
    $b = $action->handle(Field::factory()->create(), 'user', null);

    expect([$a->position, $b->position])->toBe([1, 2]);
});

it('does not duplicate and updates required', function (): void {
    $field = Field::factory()->create();
    $action = app(AssignFieldToOwner::class);

    $action->handle($field, 'user', null, false);
    $again = $action->handle($field, 'user', null, true);

    expect(FieldAssignment::query()->where('field_id', $field->id)->count())->toBe(1)
        ->and($again->required)->toBeTrue();
});

it('validates owners', function (string $ownerType, ?int $ownerId): void {
    app(AssignFieldToOwner::class)->handle(Field::factory()->create(), $ownerType, $ownerId);
})->with([
    'missing content type' => ['content_type', 9999],
    'missing media type' => ['media_type', 9999],
    'site other than 1' => ['site', 2],
    'user with id' => ['user', 5],
    'unmapped owner' => ['content', 1],
    'unknown owner' => ['banana', null],
])->throws(ValidationException::class);

it('toggles required without touching the field', function (): void {
    $field = Field::factory()->create(['translatable' => true, 'rules' => ['max' => 4]]);
    $assignment = FieldAssignment::factory()->forOwner('user')->create(['field_id' => $field->id]);

    $updated = app(UpdateFieldAssignment::class)->handle($assignment, true);

    expect($updated->required)->toBeTrue()
        ->and($field->fresh())->translatable->toBeTrue()->rules->toBe(['max' => 4]);
});

it('renumbers every assignment 1..n in the given order', function (): void {
    $rows = collect([3, 1, 1, 0])->map(fn (int $p) => FieldAssignment::factory()->forOwner('user')->create(['position' => $p]));

    app(ReorderFieldAssignments::class)->handle('user', null, [$rows[3]->id, $rows[2]->id, $rows[1]->id, $rows[0]->id]);

    expect($rows->map(fn ($r) => $r->fresh()->position)->all())->toBe([4, 3, 2, 1]);
});

it('renumbers unlisted assignments after the ordered ones, ties by id', function (): void {
    $a = FieldAssignment::factory()->forOwner('user')->create(['position' => 0]);
    $b = FieldAssignment::factory()->forOwner('user')->create(['position' => 0]);
    $c = FieldAssignment::factory()->forOwner('user')->create(['position' => 0]);

    app(ReorderFieldAssignments::class)->handle('user', null, [$c->id]);

    expect([$c->fresh()->position, $a->fresh()->position, $b->fresh()->position])->toBe([1, 2, 3]);
});

it('ignores ids of other owners', function (): void {
    $mine = FieldAssignment::factory()->forOwner('user')->create(['position' => 1]);
    $foreign = FieldAssignment::factory()->forOwner('site', 1)->create(['position' => 7]);

    app(ReorderFieldAssignments::class)->handle('user', null, [$foreign->id, $mine->id]);

    expect($foreign->fresh()->position)->toBe(7)->and($mine->fresh()->position)->toBe(1);
});

it('unassigns, renumbers and leaves stored values', function (): void {
    $type = ContentType::factory()->create();
    $first = Field::factory()->create(['handle' => 'first']);
    $second = Field::factory()->create(['handle' => 'second']);
    $a = FieldAssignment::factory()->forOwner($type)->create(['field_id' => $first->id, 'position' => 1]);
    $b = FieldAssignment::factory()->forOwner($type)->create(['field_id' => $second->id, 'position' => 2]);
    $content = Content::factory()->create(['content_type_id' => $type->id, 'fields' => ['first' => 'kept']]);

    app(UnassignFieldFromOwner::class)->handle($a);

    expect(FieldAssignment::query()->whereKey($a->id)->exists())->toBeFalse()
        ->and($b->fresh()->position)->toBe(1)
        ->and($content->fresh()->fields)->toBe(['first' => 'kept']);
});

it('requires manage-structure for every action', function (): void {
    $assignment = FieldAssignment::factory()->forOwner('user')->create();
    $field = Field::factory()->create();
    $this->actingAs(User::factory()->editor()->create());

    foreach ([
        fn () => app(AssignFieldToOwner::class)->handle($field, 'user', null),
        fn () => app(UpdateFieldAssignment::class)->handle($assignment, true),
        fn () => app(UnassignFieldFromOwner::class)->handle($assignment),
        fn () => app(ReorderFieldAssignments::class)->handle('user', null, []),
    ] as $call) {
        expect($call)->toThrow(AuthorizationException::class);
    }

    expect(FieldAssignment::query()->count())->toBe(1);
});
