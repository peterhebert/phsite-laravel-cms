<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Exceptions\UnprocessableImageException;
use App\Models\Media;
use App\Models\SiteSettings;
use App\Support\Media\DerivativePlan;
use App\Support\Media\ImagePreset;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\Encoders\PngEncoder;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\EncoderInterface;
use Throwable;

/**
 * Pure planner plus a thin renderer for on-demand image derivatives (spec 05 section 3.3).
 */
class ImageDerivativeService
{
    public function __construct(
        private readonly ImageManager $images,
        private readonly FilesystemManager $disks,
    ) {}

    /**
     * @return array<string, ImagePreset>
     */
    public function presets(): array
    {
        return SiteSettings::get()->imagePresets();
    }

    /**
     * Source window and output size for a (post-orientation) source and a preset.
     */
    public function plan(int $srcW, int $srcH, ImagePreset $preset, float $focalX = 0.5, float $focalY = 0.5): DerivativePlan
    {
        if (! $preset->isCrop()) {
            if ($srcW <= $preset->width) {
                return new DerivativePlan(0, 0, $srcW, $srcH, $srcW, $srcH, true);
            }

            return new DerivativePlan(0, 0, $srcW, $srcH, $preset->width, max(1, (int) round($srcH * $preset->width / $srcW)), false);
        }

        $tw = $preset->width;
        $th = (int) $preset->height;
        $ratio = $tw / $th;

        $k = min(1, $srcW / $tw, $srcH / $th);
        $outW = max(1, (int) floor($tw * $k));
        $outH = max(1, (int) floor($th * $k));

        if ($srcW / $srcH > $ratio) {
            $cropH = $srcH;
            $cropW = (int) round($srcH * $ratio);
        } else {
            $cropW = $srcW;
            $cropH = (int) round($srcW / $ratio);
        }

        $cropW = max(1, min($srcW, $cropW));
        $cropH = max(1, min($srcH, $cropH));

        $cropX = max(0, min($srcW - $cropW, (int) round($focalX * $srcW - $cropW / 2)));
        $cropY = max(0, min($srcH - $cropH, (int) round($focalY * $srcH - $cropH / 2)));

        return new DerivativePlan($cropX, $cropY, $cropW, $cropH, $outW, $outH, false);
    }

    /**
     * 8 hex characters; the focal point only takes part for crop presets.
     */
    public function signature(Media $media, ImagePreset $preset): string
    {
        $focal = $preset->isCrop() ? sprintf('%.3f|%.3f', $media->focal_x, $media->focal_y) : '-|-';

        return substr(sha1("{$preset->signature()}|{$focal}|{$media->size_bytes}|{$media->width}x{$media->height}"), 0, 8);
    }

    public function extension(Media $media): string
    {
        return match ($media->mime_type) {
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
            default => 'png',
        };
    }

    public function path(Media $media, ImagePreset $preset): string
    {
        return "{$media->id}/{$preset->handle}-{$this->signature($media, $preset)}.{$this->extension($media)}";
    }

    /**
     * Width/height the derivative will have, from stored dimensions only (no decoding).
     *
     * @return array{0: int, 1: int}
     */
    public function dimensions(Media $media, ImagePreset $preset): array
    {
        $plan = $this->plan((int) $media->width, (int) $media->height, $preset, $media->focal_x, $media->focal_y);

        return [$plan->outW, $plan->outH];
    }

    /**
     * Generates the derivative when missing and returns its path: a `media_cache` path, or the
     * original's path (on the media disk) for a passthrough plan.
     *
     * @throws UnprocessableImageException
     */
    public function ensure(Media $media, ImagePreset $preset): string
    {
        if (! $media->isImage() || $media->is_external || $media->path === null) {
            throw new UnprocessableImageException;
        }

        $width = (int) $media->width;
        $height = (int) $media->height;

        if ($width < 1 || $height < 1 || $width * $height > (int) config('media.max_pixels')) {
            throw new UnprocessableImageException;
        }

        $plan = $this->plan($width, $height, $preset, $media->focal_x, $media->focal_y);

        if ($plan->passthrough) {
            return $media->path;
        }

        $path = $this->path($media, $preset);

        if ($this->cache()->exists($path)) {
            return $path;
        }

        $lock = Cache::lock("media-derivative:{$media->id}:{$preset->handle}", 10);

        try {
            $lock->block(10);
        } catch (Throwable) {
            return $this->cache()->exists($path) ? $path : throw new UnprocessableImageException;
        }

        try {
            if (! $this->cache()->exists($path)) {
                $this->render($media, $plan, $path);
            }
        } finally {
            $lock->release();
        }

        return $path;
    }

    public function flushMedia(Media $media): int
    {
        $files = count($this->cache()->allFiles((string) $media->id));
        $this->cache()->deleteDirectory((string) $media->id);

        return $files;
    }

    public function flushPreset(string $handle): int
    {
        $removed = 0;

        foreach ($this->cache()->allFiles() as $file) {
            if (str_starts_with(basename($file), "{$handle}-")) {
                $this->cache()->delete($file);
                $removed++;
            }
        }

        return $removed;
    }

    public function flushAll(): int
    {
        $files = count($this->cache()->allFiles());

        foreach ($this->cache()->directories() as $directory) {
            $this->cache()->deleteDirectory($directory);
        }

        foreach ($this->cache()->files() as $file) {
            $this->cache()->delete($file);
        }

        return $files;
    }

    private function render(Media $media, DerivativePlan $plan, string $path): void
    {
        try {
            $image = $this->images->decodeBinary((string) $this->disks->disk((string) $media->disk)->get((string) $media->path));
            $image->orient();

            $encoded = $image
                ->crop($plan->cropW, $plan->cropH, $plan->cropX, $plan->cropY)
                ->resize($plan->outW, $plan->outH)
                ->encode($this->encoder($media));
        } catch (Throwable $e) {
            throw new UnprocessableImageException(previous: $e);
        }

        $temporary = "{$path}.tmp-".Str::uuid();

        $this->cache()->put($temporary, $encoded->toString());
        $this->cache()->move($temporary, $path);
    }

    private function encoder(Media $media): EncoderInterface
    {
        return match ($this->extension($media)) {
            'jpg' => new JpegEncoder((int) config('media.jpeg_quality'), strip: true),
            'webp' => new WebpEncoder((int) config('media.webp_quality'), strip: true),
            default => new PngEncoder(strip: true),
        };
    }

    private function cache(): Filesystem
    {
        return $this->disks->disk((string) config('media.cache_disk'));
    }
}
