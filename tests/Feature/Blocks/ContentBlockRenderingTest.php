<?php

declare(strict_types=1);

use App\Models\Content;
use App\Models\ContentTranslation;
use App\Models\ContentType;
use App\Models\Language;
use App\Models\Media;
use Illuminate\Support\Facades\Blade;

beforeEach(function (): void {
    Language::factory()->create(['code' => 'en', 'is_default' => true, 'position' => 1]);
    Language::factory()->create(['code' => 'fr', 'position' => 2]);
    $this->type = ContentType::factory()->create(['has_blocks' => true, 'handle' => 'static_page']);
    $this->content = Content::factory()->create(['content_type_id' => $this->type->id]);
});

/**
 * @param  list<array<string, mixed>|string>|null  $blocks
 */
function pageWith(?array $blocks, string $locale = 'en'): ContentTranslation
{
    return ContentTranslation::factory()->published()->for(test()->content)->create(['locale' => $locale, 'content_blocks' => $blocks]);
}

function renderBlocks(ContentTranslation $translation): string
{
    return Blade::render('<x-content-blocks :translation="$translation" />', ['translation' => $translation->fresh()]);
}

it('renders nothing without blocks or when the type has none', function (): void {
    expect(trim(renderBlocks(pageWith(null))))->toBe('');

    $this->type->update(['has_blocks' => false]);
    $translation = ContentTranslation::factory()->for(Content::factory()->create(['content_type_id' => $this->type->id]))->create([
        'content_blocks' => [['type' => 'rich_text', 'data' => ['body' => '<p>hidden</p>']]],
    ]);

    expect(renderBlocks($translation))->not->toContain('hidden');

    $this->type->update(['has_blocks' => true]);
    expect(renderBlocks($translation))->toContain('hidden');
});

it('renders every block type in stored order', function (): void {
    $media = Media::factory()->create();
    $listed = ContentTranslation::factory()->published()->for(Content::factory()->create(['content_type_id' => $this->type->id]))->create(['title' => 'Listed item', 'path' => 'listed-item']);

    $html = renderBlocks(pageWith([
        ['type' => 'hero', 'data' => ['heading' => 'Hero heading', 'subheading' => 'Sub', 'image_id' => $media->id, 'button_label' => 'Go', 'button_url' => '/about', 'alignment' => 'center']],
        ['type' => 'rich_text', 'data' => ['body' => '<p>Rich body</p>']],
        ['type' => 'media_embed', 'data' => ['source' => 'media', 'media_id' => $media->id, 'caption' => 'Embed caption']],
        ['type' => 'call_to_action', 'data' => ['heading' => 'CTA heading', 'text' => 'Join us', 'button_label' => 'Sign up', 'button_url' => 'https://example.com/join', 'style' => 'primary']],
        ['type' => 'content_listing', 'data' => ['content_type_id' => $this->type->id, 'limit' => 6, 'order' => 'newest', 'show_excerpt' => false]],
    ]));

    expect($html)->toContain('Hero heading', '<p>Rich body</p>', 'Embed caption', 'CTA heading', 'https://example.com/join', 'Listed item')
        ->and(strpos($html, 'Hero heading'))->toBeLessThan(strpos($html, 'Rich body'))
        ->and(strpos($html, 'Rich body'))->toBeLessThan(strpos($html, 'Embed caption'))
        ->and(strpos($html, 'Embed caption'))->toBeLessThan(strpos($html, 'CTA heading'))
        ->and(strpos($html, 'CTA heading'))->toBeLessThan(strpos($html, 'Listed item'));
});
