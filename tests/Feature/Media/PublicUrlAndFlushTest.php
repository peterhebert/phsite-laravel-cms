<?php

declare(strict_types=1);

use App\Models\Media;
use App\Models\SiteSettings;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    mediaFixtures();
});

it('builds public urls per the spec table', function (): void {
    $image = Media::factory()->image(1000, 500)->create();
    $pdf = Media::factory()->create(['mime_type' => 'application/pdf', 'path' => 'doc.pdf']);
    $external = Media::factory()->external('https://cdn.example.com/a.jpg')->create();

    expect($image->publicUrl())->toBe($image->originalUrl())
        ->and($image->publicUrl('original'))->toBe($image->originalUrl())
        ->and($image->publicUrl('nope'))->toBe($image->originalUrl())
        ->and($image->publicUrl('medium'))->toContain("/media/{$image->id}/medium/")->toContain('?v=')
        ->and($pdf->publicUrl('medium'))->toBe($pdf->originalUrl())
        ->and($external->publicUrl('medium'))->toBe('https://cdn.example.com/a.jpg')
        ->and($external->originalUrl())->toBe('https://cdn.example.com/a.jpg');
});

it('changes the version when the preset changes', function (): void {
    $media = Media::factory()->image(1000, 500)->create();
    $before = $media->publicUrl('thumb');

    $settings = SiteSettings::get();
    $settings->image_sizes = [...$settings->image_sizes, 'thumb' => ['mode' => 'crop', 'width' => 150, 'height' => 150]];
    $settings->save();

    expect($media->publicUrl('thumb'))->not->toBe($before);
});

it('flushes derivatives when the focal point changes or the media is soft deleted', function (): void {
    $a = Media::factory()->image(1000, 500)->create();
    $b = Media::factory()->image(1000, 500)->create();
    foreach ([$a, $b] as $media) {
        $this->get($media->publicUrl('thumb'))->assertOk();
    }
    $before = $a->publicUrl('thumb');

    $a->update(['focal_x' => 0.9]);

    expect(Storage::disk('media_cache')->allFiles())->toHaveCount(1)
        ->and($a->publicUrl('thumb'))->not->toBe($before);

    $b->delete();
    expect(Storage::disk('media_cache')->allFiles())->toBeEmpty();
});

it('does not flush when unrelated attributes change', function (): void {
    $media = Media::factory()->image(1000, 500)->create();
    $this->get($media->publicUrl('thumb'))->assertOk();

    $media->update(['is_published' => false]);

    expect(Storage::disk('media_cache')->allFiles())->toHaveCount(1);
});
