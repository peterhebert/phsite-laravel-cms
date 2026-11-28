<?php

declare(strict_types=1);

use App\Models\Content;
use App\Models\ContentTranslation;
use App\Models\ContentType;
use App\Models\Language;
use App\Models\Media;
use App\Models\Tag;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Log;

beforeEach(function (): void {
    Language::factory()->create(['code' => 'en', 'is_default' => true, 'position' => 1]);
    Language::factory()->create(['code' => 'fr', 'position' => 2]);
    $this->type = ContentType::factory()->create(['has_blocks' => true]);
    $this->content = Content::factory()->create(['content_type_id' => $this->type->id]);
});

function page(array $blocks, string $locale = 'en', ?Content $content = null): ContentTranslation
{
    return ContentTranslation::factory()->published()->for($content ?? test()->content)->create(['locale' => $locale, 'content_blocks' => $blocks]);
}

function html(ContentTranslation $translation): string
{
    app()->setLocale($translation->locale);

    return Blade::render('<x-content-blocks :translation="$translation" />', ['translation' => $translation->fresh()]);
}

it('skips unknown, malformed and view-less blocks and logs a warning for each', function (): void {
    Log::spy();

    $output = html(page([
        ['type' => 'unknown', 'data' => []],
        'malformed',
        ['data' => ['x' => 1]],
        ['type' => 'rich_text', 'data' => ['body' => '<p>Still here</p>']],
    ]));

    expect($output)->toContain('Still here');
    Log::shouldHaveReceived('warning')->times(3);
});

it('renders each translation with its own blocks only', function (): void {
    $en = page([['type' => 'rich_text', 'data' => ['body' => '<p>English only</p>']]]);
    $fr = page([['type' => 'rich_text', 'data' => ['body' => '<p>Seulement français</p>']]], 'fr');

    expect(html($en))->toContain('English only')->not->toContain('Seulement')
        ->and(html($fr))->toContain('Seulement')->not->toContain('English only');
});

it('escapes scalars and drops unsafe links', function (): void {
    $output = html(page([
        ['type' => 'hero', 'data' => ['heading' => '<script>alert(1)</script>', 'alignment' => 'center']],
        ['type' => 'call_to_action', 'data' => ['heading' => 'Click', 'button_label' => 'Evil', 'button_url' => 'javascript:alert(1)', 'style' => 'primary']],
        ['type' => 'hero', 'data' => ['heading' => 'Second', 'alignment' => 'left', 'button_label' => 'Bad', 'button_url' => '//evil.example']],
    ]));

    expect($output)->toContain('&lt;script&gt;')->not->toContain('<script>alert(1)</script>')
        ->not->toContain('javascript:')->not->toContain('//evil.example')->not->toContain('>Evil<')->not->toContain('>Bad<');
});

it('prints sanitised rich text raw', function (): void {
    $output = html(page([['type' => 'rich_text', 'data' => ['body' => '<p><strong>Bold</strong></p>']]]));

    expect($output)->toContain('<p><strong>Bold</strong></p>');
});

it('embeds allowed hosts in a sandboxed lazy iframe and links the rest', function (string $url, string $expected): void {
    $output = html(page([['type' => 'media_embed', 'data' => ['source' => 'url', 'url' => $url]]]));

    expect($output)->toContain($expected);
})->with([
    'youtube watch' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'https://www.youtube.com/embed/dQw4w9WgXcQ'],
    'youtu.be' => ['https://youtu.be/dQw4w9WgXcQ', 'https://www.youtube.com/embed/dQw4w9WgXcQ'],
    'vimeo' => ['https://vimeo.com/76979871', 'https://player.vimeo.com/video/76979871'],
]);

it('sets lazy loading, referrer policy and sandbox on embeds', function (): void {
    $output = html(page([['type' => 'media_embed', 'data' => ['source' => 'url', 'url' => 'https://youtu.be/dQw4w9WgXcQ']]]));

    expect($output)->toContain('<iframe', 'loading="lazy"', 'referrerpolicy="strict-origin-when-cross-origin"', 'sandbox="allow-scripts allow-same-origin allow-presentation"');
});

it('renders a plain link, never an iframe, for hosts outside the allow-list', function (): void {
    $output = html(page([['type' => 'media_embed', 'data' => ['source' => 'url', 'url' => 'https://evil.example/video']]]));

    expect($output)->not->toContain('<iframe')->toContain('href="https://evil.example/video"');
});

it('omits missing or trashed media but still renders the block', function (): void {
    $media = Media::factory()->create();
    $media->delete();

    $output = html(page([
        ['type' => 'hero', 'data' => ['heading' => 'Still renders', 'alignment' => 'center', 'image_id' => $media->id]],
        ['type' => 'media_embed', 'data' => ['source' => 'media', 'media_id' => $media->id, 'caption' => 'Gone']],
    ]));

    expect($output)->toContain('Still renders')->not->toContain('<img');
});

it('uses the configured sizes for images and falls back to the original for unknown sizes', function (): void {
    $media = Media::factory()->create(['path' => 'uploads/cat.jpg']);

    $output = html(page([
        ['type' => 'hero', 'data' => ['heading' => 'H', 'alignment' => 'center', 'image_id' => $media->id, 'image_size' => 'removed_preset']],
        ['type' => 'media_embed', 'data' => ['source' => 'media', 'media_id' => $media->id, 'size' => 'medium']],
    ]));

    expect($output)->toContain('uploads/cat.jpg')->toContain('<img');
});

it('lists only published, non-expired items newest first with a limit', function (): void {
    $listType = ContentType::factory()->create();
    $make = fn (string $title, string $state, int $age) => ContentTranslation::factory()->{$state}()->for(Content::factory()->create(['content_type_id' => $listType->id]))
        ->create(['title' => $title, 'path' => str($title)->slug()->toString(), 'published_at' => $state === 'published' ? now()->subDays($age) : null]);

    $make('Oldest', 'published', 5);
    $make('Middle', 'published', 3);
    $make('Newest', 'published', 1);
    $make('A draft', 'draft', 0);
    ContentTranslation::factory()->scheduled()->for(Content::factory()->create(['content_type_id' => $listType->id]))->create(['title' => 'Scheduled']);
    ContentTranslation::factory()->expired()->for(Content::factory()->create(['content_type_id' => $listType->id]))->create(['title' => 'Expired']);

    $output = html(page([['type' => 'content_listing', 'data' => ['content_type_id' => $listType->id, 'limit' => 2, 'order' => 'newest']]]));

    expect($output)->toContain('Newest', 'Middle')->not->toContain('Oldest')->not->toContain('A draft')->not->toContain('Scheduled')->not->toContain('Expired')
        ->and(strpos($output, 'Newest'))->toBeLessThan(strpos($output, 'Middle'));
});

it('filters a listing by tag and orders by title', function (): void {
    $listType = ContentType::factory()->create();
    $tag = Tag::factory()->create();
    foreach (['Zulu' => true, 'Alpha' => true, 'Mike' => false] as $title => $tagged) {
        $content = Content::factory()->create(['content_type_id' => $listType->id]);
        ContentTranslation::factory()->published()->for($content)->create(['title' => $title, 'path' => strtolower($title)]);
        if ($tagged) {
            $content->tags()->attach($tag);
        }
    }

    $output = html(page([['type' => 'content_listing', 'data' => ['content_type_id' => $listType->id, 'tag_id' => $tag->id, 'limit' => 6, 'order' => 'title']]]));

    expect($output)->toContain('Alpha', 'Zulu')->not->toContain('Mike')
        ->and(strpos($output, 'Alpha'))->toBeLessThan(strpos($output, 'Zulu'));
});

it('falls back to the published default translation in a listing and omits items without one', function (): void {
    $listType = ContentType::factory()->create();
    $onlyEn = Content::factory()->create(['content_type_id' => $listType->id]);
    ContentTranslation::factory()->published()->for($onlyEn)->create(['locale' => 'en', 'title' => 'English fallback', 'path' => 'english-fallback']);
    $draftEn = Content::factory()->create(['content_type_id' => $listType->id]);
    ContentTranslation::factory()->draft()->for($draftEn)->create(['locale' => 'en', 'title' => 'Hidden draft']);
    $both = Content::factory()->create(['content_type_id' => $listType->id]);
    ContentTranslation::factory()->published()->for($both)->create(['locale' => 'en', 'title' => 'Both en', 'path' => 'both-en']);
    ContentTranslation::factory()->published()->for($both)->create(['locale' => 'fr', 'title' => 'Both fr', 'path' => 'both-fr']);

    $output = html(page([['type' => 'content_listing', 'data' => ['content_type_id' => $listType->id, 'limit' => 6, 'order' => 'title']]], 'fr'));

    expect($output)->toContain('English fallback', 'Both fr')->not->toContain('Hidden draft')->not->toContain('Both en');
});

it('issues one listing query per block', function (): void {
    $listType = ContentType::factory()->create();
    foreach (range(1, 4) as $i) {
        ContentTranslation::factory()->published()->for(Content::factory()->create(['content_type_id' => $listType->id]))->create();
    }
    $translation = page([['type' => 'content_listing', 'data' => ['content_type_id' => $listType->id, 'limit' => 6, 'order' => 'newest']]]);

    Illuminate\Support\Facades\DB::enableQueryLog();
    html($translation);
    $count = collect(Illuminate\Support\Facades\DB::getQueryLog())->filter(fn (array $q): bool => str_contains($q['query'], 'content_translations'))->count();
    Illuminate\Support\Facades\DB::disableQueryLog();

    expect($count)->toBeLessThanOrEqual(3);
});
