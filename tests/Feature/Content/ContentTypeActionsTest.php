<?php

declare(strict_types=1);

use App\Actions\ContentTypes\DeleteContentType;
use App\Actions\ContentTypes\SaveContentType;
use App\Exceptions\ContentTypeRuleException;
use App\Models\Content;
use App\Models\ContentType;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * @return array<string, mixed>
 */
function typeData(array $overrides = []): array
{
    return array_merge([
        'handle' => 'news',
        'label' => ['en' => 'News'],
        'template' => 'content.news',
        'is_index' => false,
        'parent_type_id' => null,
        'show_on_home' => true,
        'in_feed' => true,
        'children_in_menu' => true,
        'has_blocks' => false,
    ], $overrides);
}

beforeEach(function (): void {
    $this->actingAs(User::factory()->admin()->create());
});

it('creates a content type', function (): void {
    $type = app(SaveContentType::class)->handle(null, typeData());

    expect($type->handle)->toBe('news')
        ->and($type->getTranslation('label', 'en'))->toBe('News')
        ->and($type->template)->toBe('content.news');
});

it('forces parent_type_id to null for an index type', function (): void {
    $parent = ContentType::factory()->create();

    $type = app(SaveContentType::class)->handle(null, typeData(['is_index' => true, 'parent_type_id' => $parent->id]));

    expect($type->parent_type_id)->toBeNull()->and($type->is_index)->toBeTrue();
});

it('forbids a type being its own parent and parent cycles', function (): void {
    $a = ContentType::factory()->create();
    $b = ContentType::factory()->create(['parent_type_id' => $a->id]);

    expect(fn () => app(SaveContentType::class)->handle($a, typeData(['handle' => $a->handle, 'parent_type_id' => $a->id])))
        ->toThrow(ContentTypeRuleException::class);
    expect(fn () => app(SaveContentType::class)->handle($a, typeData(['handle' => $a->handle, 'parent_type_id' => $b->id])))
        ->toThrow(ContentTypeRuleException::class);

    expect($a->fresh()->parent_type_id)->toBeNull();
});

it('rejects an unknown parent type', function (): void {
    expect(fn () => app(SaveContentType::class)->handle(null, typeData(['parent_type_id' => 9999])))
        ->toThrow(ValidationException::class);
});

it('validates handle and template format', function (array $override): void {
    expect(fn () => app(SaveContentType::class)->handle(null, typeData($override)))
        ->toThrow(ValidationException::class);
})->with([
    'bad handle' => [['handle' => 'Bad Handle']],
    'bad template' => [['template' => 'news']],
    'missing default label' => [['label' => ['fr' => 'Actualités']]],
]);

it('keeps the handle immutable on update', function (): void {
    $type = ContentType::factory()->create(['handle' => 'keepme']);

    $saved = app(SaveContentType::class)->handle($type, typeData(['handle' => 'changed', 'template' => 'content.keepme']));

    expect($saved->handle)->toBe('keepme');
});

it('refuses to turn is_index off while children exist and lists offenders', function (): void {
    $blog = ContentType::factory()->create(['is_index' => true]);
    $entry = ContentType::factory()->create(['parent_type_id' => $blog->id]);
    $blogContent = Content::factory()->create(['content_type_id' => $blog->id]);
    $child = Content::factory()->create(['content_type_id' => $entry->id, 'parent_id' => $blogContent->id]);

    try {
        app(SaveContentType::class)->handle($blog, typeData(['handle' => $blog->handle, 'template' => $blog->template, 'is_index' => false]));
        $this->fail('expected exception');
    } catch (ContentTypeRuleException $e) {
        expect($e->getMessage())->toContain((string) $child->id);
    }

    expect($blog->fresh()->is_index)->toBeTrue();
});

it('refuses to change parent_type_id when existing contents would break the rules', function (): void {
    $blog = ContentType::factory()->create(['is_index' => true]);
    $other = ContentType::factory()->create(['is_index' => true]);
    $entry = ContentType::factory()->create(['parent_type_id' => $blog->id]);
    $parent = Content::factory()->create(['content_type_id' => $blog->id]);
    Content::factory()->create(['content_type_id' => $entry->id, 'parent_id' => $parent->id]);

    expect(fn () => app(SaveContentType::class)->handle($entry, typeData(['handle' => $entry->handle, 'template' => $entry->template, 'parent_type_id' => $other->id])))
        ->toThrow(ContentTypeRuleException::class);

    expect($entry->fresh()->parent_type_id)->toBe($blog->id);
});

it('deletes an unused type and blocks one with contents', function (): void {
    $free = ContentType::factory()->create();
    $used = ContentType::factory()->create();
    Content::factory()->create(['content_type_id' => $used->id]);

    app(DeleteContentType::class)->handle($free);
    expect(ContentType::query()->whereKey($free->id)->exists())->toBeFalse();

    expect(fn () => app(DeleteContentType::class)->handle($used))->toThrow(ContentTypeRuleException::class);
    expect(ContentType::query()->whereKey($used->id)->exists())->toBeTrue();
});

it('requires manage-structure', function (): void {
    $this->actingAs(User::factory()->editor()->create());

    expect(fn () => app(SaveContentType::class)->handle(null, typeData()))->toThrow(AuthorizationException::class);
    expect(fn () => app(DeleteContentType::class)->handle(ContentType::factory()->create()))->toThrow(AuthorizationException::class);
});
