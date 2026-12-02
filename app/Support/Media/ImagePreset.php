<?php

declare(strict_types=1);

namespace App\Support\Media;

use InvalidArgumentException;

/**
 * One configured image size (spec 05 section 2.3): `scale` bounds the width, `crop` yields width x height.
 */
final readonly class ImagePreset
{
    public const HANDLE_PATTERN = '/^[a-z][a-z0-9_]{0,29}$/';

    public function __construct(
        public string $handle,
        public PresetMode $mode,
        public int $width,
        public ?int $height = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data  `{mode, width, height}` as stored in site_settings.image_sizes
     *
     * @throws InvalidArgumentException
     */
    public static function fromArray(string $handle, array $data): self
    {
        if (preg_match(self::HANDLE_PATTERN, $handle) !== 1) {
            throw new InvalidArgumentException("Invalid image preset handle [{$handle}].");
        }

        $mode = PresetMode::tryFrom((string) ($data['mode'] ?? ''));
        $width = $data['width'] ?? null;
        $height = $data['height'] ?? null;

        if ($mode === null || ! is_int($width) || $width < 1) {
            throw new InvalidArgumentException("Invalid image preset [{$handle}].");
        }

        if ($mode === PresetMode::Crop && (! is_int($height) || $height < 1)) {
            throw new InvalidArgumentException("Crop preset [{$handle}] needs a height.");
        }

        return new self($handle, $mode, $width, $mode === PresetMode::Crop ? $height : null);
    }

    public function isCrop(): bool
    {
        return $this->mode === PresetMode::Crop;
    }

    /**
     * First 8 hex characters of sha1("{mode}:{width}:{height}").
     */
    public function signature(): string
    {
        return substr(sha1("{$this->mode->value}:{$this->width}:{$this->height}"), 0, 8);
    }
}
