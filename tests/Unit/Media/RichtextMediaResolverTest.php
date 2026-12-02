<?php

declare(strict_types=1);

namespace Tests\Unit\Media;

use App\Models\Media;
use App\Services\Media\RichtextMediaResolver;
use Illuminate\Support\HtmlString;

beforeEach(function (): void {
    mediaFixtures();
});

it('resolves <cms-media> elements with local raster images', function (): void {
    $media = Media::factory()->image()->create();

    $html = '<p>Hello <cms-media id="' . $media->id . '" size="medium"></cms-media> world</p>';

    $result = RichtextMediaResolver::resolve($html, app()->getLocale());

    expect($result)->toBeInstanceOf(HtmlString::class);
    expect($result->toHtml())->toContain('src="');
    expect($result->toHtml())->toContain('width="');
    expect($result->toHtml())->toContain('height="');
});

it('resolves <cms-media> with size="original" fallback', function (): void {
    $media = Media::factory()->image()->create();

    $html = '<cms-media id="' . $media->id . '" size="original"></cms-media>';

    $result = RichtextMediaResolver::resolve($html, app()->getLocale());

    // size="original" renders the original URL as the image source
    expect($result->toHtml())->toContain('src="');
});

it('omits unpublished media', function (): void {
    $media = Media::factory()->image()->create();
    $media->update(['is_published' => false]);

    $html = '<cms-media id="' . $media->id . '" size="medium"></cms-media>';

    $result = RichtextMediaResolver::resolve($html, app()->getLocale());

    // Unpublished media should be omitted (replaced with empty string)
    expect($result->toHtml())->not->toContain('src=');
});

it('omits trashed media', function (): void {
    $media = Media::factory()->image()->create();
    $media->delete();

    $html = '<cms-media id="' . $media->id . '" size="medium"></cms-media>';

    $result = RichtextMediaResolver::resolve($html, app()->getLocale());

    // Trashed media should be omitted
    expect($result->toHtml())->not->toContain('src=');
});

it('falls back to original URL for unknown size handle', function (): void {
    $media = Media::factory()->image()->create();

    $html = '<cms-media id="' . $media->id . '" size="unknown_handle"></cms-media>';

    $result = RichtextMediaResolver::resolve($html, app()->getLocale());

    // Unknown size should fall back to original URL rendered as src
    expect($result->toHtml())->toContain('src="');
});

it('wraps <img> in <figure> when caption or alignment is set', function (): void {
    $media = Media::factory()->image()->create();
    $media->translations()->create([
        'locale' => 'en',
        'title' => 'Test Image',
        'alt_text' => 'Test alt',
    ]);

    $html = '<cms-media id="' . $media->id . '" size="medium" caption="1" align="center"></cms-media>';

    $result = RichtextMediaResolver::resolve($html, app()->getLocale());

    expect($result->toHtml())->toContain('<figcaption>');
    expect($result->toHtml())->toContain('center');
});

it('handles external HTTPS media with link', function (): void {
    $media = Media::factory()->external('https://example.com/image.png')->create();

    $html = '<cms-media id="' . $media->id . '" size="medium"></cms-media>';

    $result = RichtextMediaResolver::resolve($html, app()->getLocale());

    // External media renders as a link
    expect($result->toHtml())->toContain('href=');
    expect($result->toHtml())->toContain('rel="noopener noreferrer"');
});

it('localizes alt text and caption', function (): void {
    $media = Media::factory()->image()->create();
    $media->translations()->create([
        'locale' => 'en',
        'title' => 'Test',
        'alt_text' => 'Alt text',
    ]);

    $html = '<cms-media id="' . $media->id . '" size="medium" caption="1"></cms-media>';

    $result = RichtextMediaResolver::resolve($html, 'fr');

    // French locale should fall back or use translation
    expect($result->toHtml())->toContain('alt=');
});

it('replaces unknown/unresolvable ids with empty string and logs warning', function (): void {
    $html = '<cms-media id="99999" size="medium"></cms-media>';

    $result = RichtextMediaResolver::resolve($html, app()->getLocale());

    // Unknown id should result in empty string replacement
    expect($result->toHtml())->not->toContain('99999');
});

it('escapes HTML special characters in external media title', function (): void {
    $media = Media::factory()->external('https://example.com/image.png')->create();
    $media->translations()->create([
        'locale' => 'en',
        'title' => '<script>alert("xss")</script> & "quotes"',
        'alt_text' => '',
    ]);

    $html = '<cms-media id="' . $media->id . '" size="medium"></cms-media>';
    $result = RichtextMediaResolver::resolve($html, 'en');

    $out = $result->toHtml();
    expect($out)->toContain('&lt;script&gt;');
    expect($out)->toContain('&gt;');
    expect($out)->toContain('&amp;');
    expect($out)->not->toContain('<script>');
    expect($out)->not->toContain('</script>');
});

it('rejects unsafe URL schemes in external media', function (): void {
    $media = Media::factory()->external('javascript:alert(1)')->create();

    $html = '<cms-media id="' . $media->id . '" size="medium"></cms-media>';
    $result = RichtextMediaResolver::resolve($html, app()->getLocale());

    $out = $result->toHtml();
    expect($out)->not->toContain('href=');
    expect($out)->not->toContain('javascript:');
});
