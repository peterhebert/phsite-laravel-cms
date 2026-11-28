<?php

declare(strict_types=1);

use App\Actions\Content\SaveContentBlocks;
use App\Models\Content;
use App\Models\ContentTranslation;
use App\Models\ContentType;
use App\Models\Language;
use App\Models\Media;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    Language::factory()->create(['code' => 'en', 'is_default' => true, 'position' => 1]);
    $this->type = ContentType::factory()->create(['has_blocks' => true]);
    $this->translation = ContentTranslation::factory()
        ->for(Content::factory()->create(['content_type_id' => $this->type->id]))
        ->create(['locale' => 'en']);
});

/**
 * @param  array<string, mixed>  $data
 * @return array{type: string, data: array<string, mixed>}
 */
function heroBlock(array $data = []): array
{
    return ['type' => 'hero', 'data' => array_merge(['heading' => 'Welcome', 'alignment' => 'center'], $data)];
}

it('stores a list in display order with type and data only', function (): void {
    $stored = app(SaveContentBlocks::class)->handle($this->translation, [
        'b6f1' => ['type' => 'hero', 'data' => ['heading' => ' Welcome ', 'alignment' => 'center', 'junk' => 'x'], 'extra' => 1],
        'c2d9' => ['type' => 'rich_text', 'data' => ['body' => '<p>Hello</p>']],
    ]);

    expect($stored)->toBe([
        ['type' => 'hero', 'data' => ['heading' => 'Welcome', 'alignment' => 'center']],
        ['type' => 'rich_text', 'data' => ['body' => '<p>Hello</p>']],
    ])->and($this->translation->fresh()->content_blocks)->toBe($stored);
});

it('stores null for empty input', function (?array $blocks): void {
    $this->translation->update(['content_blocks' => [heroBlock()]]);

    expect(app(SaveContentBlocks::class)->handle($this->translation, $blocks))->toBeNull()
        ->and($this->translation->fresh()->content_blocks)->toBeNull();
})->with(['null' => [null], 'empty' => [[]]]);

it('keeps stored blocks and ignores the payload when the type has no blocks', function (): void {
    $this->type->update(['has_blocks' => false]);
    $this->translation->update(['content_blocks' => [heroBlock()]]);
    $translation = ContentTranslation::query()->findOrFail($this->translation->id);

    $result = app(SaveContentBlocks::class)->handle($translation, [['type' => 'rich_text', 'data' => ['body' => '<p>x</p>']]]);

    expect($result)->toBe([heroBlock()])->and($translation->fresh()->content_blocks)->toBe([heroBlock()]);
});

it('purifies rich text bodies', function (): void {
    $stored = app(SaveContentBlocks::class)->handle($this->translation, [
        ['type' => 'rich_text', 'data' => ['body' => '<p>Hi</p><script>alert(1)</script><a href="javascript:alert(1)" onclick="x()">x</a>']],
    ]);

    expect($stored[0]['data']['body'])->toContain('<p>Hi</p>')->not->toContain('<script')->not->toContain('javascript:')->not->toContain('onclick');
});

it('stores media references, sizes and a listing with its defaults', function (): void {
    $media = Media::factory()->create();
    $other = ContentType::factory()->create();

    $stored = app(SaveContentBlocks::class)->handle($this->translation, [
        heroBlock(['image_id' => (string) $media->id, 'image_size' => 'large', 'button_label' => 'Go', 'button_url' => '/about']),
        ['type' => 'media_embed', 'data' => ['source' => 'media', 'media_id' => $media->id, 'size' => 'medium', 'caption' => 'Cap']],
        ['type' => 'media_embed', 'data' => ['source' => 'url', 'url' => 'https://youtu.be/dQw4w9WgXcQ', 'media_id' => $media->id]],
        ['type' => 'call_to_action', 'data' => ['heading' => 'Join', 'button_label' => 'Now', 'button_url' => 'https://example.com', 'style' => 'primary']],
        ['type' => 'content_listing', 'data' => ['content_type_id' => (string) $other->id, 'limit' => '6', 'order' => 'newest', 'show_excerpt' => true]],
    ]);

    expect($stored[0]['data'])->toBe(['heading' => 'Welcome', 'image_id' => $media->id, 'image_size' => 'large', 'button_label' => 'Go', 'button_url' => '/about', 'alignment' => 'center'])
        ->and($stored[1]['data'])->toBe(['source' => 'media', 'media_id' => $media->id, 'size' => 'medium', 'caption' => 'Cap'])
        ->and($stored[2]['data'])->toBe(['source' => 'url', 'url' => 'https://youtu.be/dQw4w9WgXcQ'])
        ->and($stored[4]['data'])->toBe(['content_type_id' => $other->id, 'limit' => 6, 'order' => 'newest', 'show_excerpt' => true]);
});

it('rejects invalid blocks and stores nothing', function (array $blocks): void {
    $this->translation->update(['content_blocks' => [heroBlock()]]);

    expect(fn () => app(SaveContentBlocks::class)->handle($this->translation, $blocks))->toThrow(ValidationException::class)
        ->and($this->translation->fresh()->content_blocks)->toBe([heroBlock()]);
})->with([
    'hero without heading' => [[['type' => 'hero', 'data' => ['alignment' => 'center']]]],
    'button label without url' => [[['type' => 'hero', 'data' => ['heading' => 'x', 'alignment' => 'center', 'button_label' => 'Go']]]],
    'javascript url' => [[['type' => 'hero', 'data' => ['heading' => 'x', 'alignment' => 'center', 'button_label' => 'Go', 'button_url' => 'javascript:alert(1)']]]],
    'bad alignment' => [[['type' => 'hero', 'data' => ['heading' => 'x', 'alignment' => 'right']]]],
    'unknown image' => [[['type' => 'hero', 'data' => ['heading' => 'x', 'alignment' => 'center', 'image_id' => 9999]]]],
    'unknown image size' => [[['type' => 'hero', 'data' => ['heading' => 'x', 'alignment' => 'center', 'image_size' => 'nope']]]],
    'http embed' => [[['type' => 'media_embed', 'data' => ['source' => 'url', 'url' => 'http://youtu.be/abc']]]],
    'embed without media' => [[['type' => 'media_embed', 'data' => ['source' => 'media']]]],
    'unknown type' => [[['type' => 'unknown', 'data' => []]]],
    'malformed item' => [['just a string']],
    'missing type' => [[['data' => ['heading' => 'x']]]],
    'cta without button' => [[['type' => 'call_to_action', 'data' => ['heading' => 'x', 'style' => 'primary']]]],
    'listing limit zero' => [[['type' => 'content_listing', 'data' => ['content_type_id' => 1, 'limit' => 0, 'order' => 'newest']]]],
    'listing limit above max' => [[['type' => 'content_listing', 'data' => ['content_type_id' => 1, 'limit' => 25, 'order' => 'newest']]]],
    'listing unknown type' => [[['type' => 'content_listing', 'data' => ['content_type_id' => 9999, 'limit' => 6, 'order' => 'newest']]]],
    'too many blocks' => [array_fill(0, 51, ['type' => 'rich_text', 'data' => ['body' => '<p>x</p>']])],
]);

it('rejects a soft deleted image', function (): void {
    $media = Media::factory()->create();
    $media->delete();

    app(SaveContentBlocks::class)->handle($this->translation, [heroBlock(['image_id' => $media->id])]);
})->throws(ValidationException::class);

it('accepts exactly the maximum number of blocks', function (): void {
    $stored = app(SaveContentBlocks::class)->handle($this->translation, array_fill(0, 50, ['type' => 'rich_text', 'data' => ['body' => '<p>x</p>']]));

    expect($stored)->toHaveCount(50);
});
