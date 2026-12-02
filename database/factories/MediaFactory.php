<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Media;
use App\Models\MediaType;
use Illuminate\Support\Facades\Storage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Media>
 */
class MediaFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->lexify('image-????????').'.jpg';

        return [
            'media_type_id' => null,
            'disk' => 'media',
            'path' => 'uploads/'.$name,
            'directory' => 'uploads',
            'is_external' => false,
            'mime_type' => 'image/jpeg',
            'size_bytes' => 1024,
            'width' => 800,
            'height' => 600,
            'is_published' => true,
        ];
    }

    /**
     * A generated raster image written to the `media` disk (fake it in tests).
     */
    public function image(int $width = 800, int $height = 600, string $extension = 'png'): static
    {
        $name = fake()->unique()->lexify('photo-????????').'.'.$extension;
        $canvas = imagecreatetruecolor($width, $height);
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 40, 120, 200));

        ob_start();
        $extension === 'jpg' ? imagejpeg($canvas) : imagepng($canvas);
        $binary = (string) ob_get_clean();

        Storage::disk('media')->put("uploads/{$name}", $binary);

        return $this->state(fn (): array => [
            'path' => "uploads/{$name}",
            'directory' => 'uploads',
            'mime_type' => $extension === 'jpg' ? 'image/jpeg' : 'image/png',
            'size_bytes' => strlen($binary),
            'width' => $width,
            'height' => $height,
        ]);
    }

    public function external(string $url, string $mimeType = 'video/external'): static
    {
        return $this->state(fn (): array => [
            'disk' => 'media',
            'path' => null,
            'directory' => '',
            'is_external' => true,
            'external_url' => $url,
            'mime_type' => $mimeType,
            'size_bytes' => null,
            'width' => null,
            'height' => null,
        ]);
    }

    public function unpublished(): static
    {
        return $this->state(fn (): array => ['is_published' => false]);
    }

    public function withFocal(float $x, float $y): static
    {
        return $this->state(fn (): array => ['focal_x' => $x, 'focal_y' => $y]);
    }

    public function ofType(string $handle): static
    {
        return $this->state(fn (): array => [
            'media_type_id' => MediaType::query()->firstOrCreate(['handle' => $handle], ['mime_prefix' => $handle])->id,
        ]);
    }
}
