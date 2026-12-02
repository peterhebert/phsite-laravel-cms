<?php

declare(strict_types=1);

use App\Events\ImagePresetsChanged;
use App\Listeners\ClearMediaCacheOnPresetsChanged;
use App\Models\SiteSettings;
use App\Support\Media\ImagePreset;
use App\Support\Media\PresetMode;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;

it("exposes the seeded presets as ImagePreset objects", function (): void {
    mediaFixtures();
    $presets = SiteSettings::get()->imagePresets();

    expect(array_keys($presets))->toBe(['thumb', 'small', 'medium', 'large'])
        ->and($presets['thumb'])->toBeInstanceOf(ImagePreset::class)
        ->and($presets['thumb']->mode)->toBe(PresetMode::Crop)
        ->and([$presets['thumb']->width, $presets['thumb']->height])->toBe([120, 120])
        ->and([$presets['medium']->mode, $presets['medium']->width, $presets['medium']->height])->toBe([PresetMode::Scale, 480, null])
        ->and(SiteSettings::get()->preset('large')?->width)->toBe(795)
        ->and(SiteSettings::get()->preset('nope'))->toBeNull();
});

it("skips malformed stored presets", function (): void {
    mediaFixtures();
    $settings = SiteSettings::get();
    $settings->image_sizes = [...$settings->image_sizes, 'broken' => ['mode' => 'crop', 'width' => 10, 'height' => null]];
    $settings->save();

    expect(array_keys(SiteSettings::get()->imagePresets()))->toBe(['thumb', 'small', 'medium', 'large']);
});

it("flushes the media cache when the presets changed event fires", function (): void {
    mediaFixtures();
    Storage::disk('media_cache')->put('1/thumb-abcd1234.png', 'x');

    expect(Event::hasListeners(ImagePresetsChanged::class))->toBeTrue();

    (new ClearMediaCacheOnPresetsChanged)->handle(new ImagePresetsChanged);

    Storage::disk('media_cache')->assertMissing('1/thumb-abcd1234.png');
});

it('configures the media disks and keeps the cache disk URL-less', function (): void {
    expect(config('media.disk'))->toBe('media')
        ->and(config('media.cache_disk'))->toBe('media_cache')
        ->and(config('filesystems.disks.media_cache.url'))->toBeNull()
        ->and(config('filesystems.disks.media.url'))->toEndWith('/storage/media');

    foreach (['svg', 'html', 'htm', 'js', 'php', 'phtml', 'phar', 'swf', 'exe', 'bin', 'dmg'] as $forbidden) {
        expect(config('media.allowed'))->not->toHaveKey($forbidden);
    }
});
