<?php

declare(strict_types=1);

use App\Models\Media;
use App\Services\Media\ImageDerivativeService;
use App\Support\Media\ImagePreset;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Laravel\Facades\Image;

beforeEach(function (): void {
    mediaFixtures();
    $this->service = app(ImageDerivativeService::class);
});

function presetOf(string $handle): ImagePreset
{
    return app(ImageDerivativeService::class)->presets()[$handle];
}

it('renders a scale derivative with the aspect ratio kept', function (): void {
    $media = Media::factory()->image(1000, 500)->create();

    $path = $this->service->ensure($media, presetOf('medium'));
    $image = Image::decodeBinary(Storage::disk('media_cache')->get($path));

    expect($path)->toMatch('#^'.$media->id.'/medium-[0-9a-f]{8}\.png$#')
        ->and([$image->width(), $image->height()])->toBe([480, 240]);
});

it('renders tall scale derivatives and exact crops', function (): void {
    $tall = Media::factory()->image(600, 3000)->create();
    $wide = Media::factory()->image(1000, 500)->create();

    $a = Image::decodeBinary(Storage::disk('media_cache')->get($this->service->ensure($tall, presetOf('medium'))));
    $b = Image::decodeBinary(Storage::disk('media_cache')->get($this->service->ensure($wide, presetOf('thumb'))));

    expect([$a->width(), $a->height()])->toBe([480, 2400])
        ->and([$b->width(), $b->height()])->toBe([120, 120]);
});

it('never upscales crops and passes small scale sources through', function (): void {
    $small = Media::factory()->image(100, 100)->create();
    $narrow = Media::factory()->image(300, 200)->create();

    $crop = Image::decodeBinary(Storage::disk('media_cache')->get($this->service->ensure($small, presetOf('thumb'))));
    $pass = $this->service->ensure($narrow, presetOf('medium'));

    expect([$crop->width(), $crop->height()])->toBe([100, 100])
        ->and($pass)->toBe($narrow->path)
        ->and(Storage::disk('media_cache')->exists($pass))->toBeFalse();
});

it('crops around the focal point', function (): void {
    $right = Media::factory()->image(1000, 500)->withFocal(0.95, 0.5)->create();
    $left = Media::factory()->image(1000, 500)->withFocal(0.05, 0.5)->create();

    foreach ([$right, $left] as $media) {
        // Paint the right-hand 400px red on the stored original.
        $source = imagecreatetruecolor(1000, 500);
        imagefill($source, 0, 0, (int) imagecolorallocate($source, 255, 255, 255));
        imagefilledrectangle($source, 600, 0, 999, 499, (int) imagecolorallocate($source, 255, 0, 0));
        ob_start();
        imagepng($source);
        Storage::disk('media')->put($media->path, (string) ob_get_clean());
    }

    $centre = fn (Media $media) => Image::decodeBinary(Storage::disk('media_cache')->get($this->service->ensure($media, presetOf('thumb'))))
        ->colorAt(60, 60)->toHex();

    expect(strtolower((string) $centre($right)))->toContain('ff0000')
        ->and(strtolower((string) $centre($left)))->not->toContain('ff0000');
});

it('keeps the scale signature stable across focal changes but not the crop one', function (): void {
    $media = Media::factory()->image(1000, 500)->create();
    $scale = $this->service->signature($media, presetOf('medium'));
    $crop = $this->service->signature($media, presetOf('thumb'));

    $media->focal_x = 0.9;

    expect($this->service->signature($media, presetOf('medium')))->toBe($scale)
        ->and($this->service->signature($media, presetOf('thumb')))->not->toBe($crop);
});

it('reuses cached derivatives', function (): void {
    $media = Media::factory()->image(1000, 500)->create();

    $path = $this->service->ensure($media, presetOf('medium'));
    Storage::disk('media_cache')->put($path, 'sentinel');

    expect($this->service->ensure($media, presetOf('medium')))->toBe($path)
        ->and(Storage::disk('media_cache')->get($path))->toBe('sentinel');
});

it('strips metadata from derivatives', function (): void {
    $media = Media::factory()->image(1000, 500, 'jpg')->create();

    $binary = Storage::disk('media_cache')->get($this->service->ensure($media, presetOf('medium')));

    expect($binary)->not->toContain('Exif')->not->toContain('GPS');
});

it('refuses non-raster and oversized sources', function (): void {
    $pdf = Media::factory()->create(['mime_type' => 'application/pdf', 'path' => 'doc.pdf']);
    Storage::disk('media')->put('doc.pdf', '%PDF-1.4');
    $big = Media::factory()->image(100, 100)->create();
    config(['media.max_pixels' => 50]);

    expect(fn () => $this->service->ensure($pdf, presetOf('medium')))->toThrow(App\Exceptions\UnprocessableImageException::class)
        ->and(fn () => $this->service->ensure($big, presetOf('thumb')))->toThrow(App\Exceptions\UnprocessableImageException::class);
});

it('flushes one media or everything', function (): void {
    $a = Media::factory()->image(1000, 500)->create();
    $b = Media::factory()->image(1000, 500)->create();
    foreach ([$a, $b] as $media) {
        $this->service->ensure($media, presetOf('medium'));
        $this->service->ensure($media, presetOf('thumb'));
    }

    expect($this->service->flushMedia($a))->toBe(2)
        ->and(Storage::disk('media_cache')->allFiles())->toHaveCount(2)
        ->and($this->service->flushPreset('thumb'))->toBe(1)
        ->and(Storage::disk('media_cache')->allFiles())->toHaveCount(1)
        ->and($this->service->flushAll())->toBe(1)
        ->and(Storage::disk('media_cache')->allFiles())->toBeEmpty();
});
