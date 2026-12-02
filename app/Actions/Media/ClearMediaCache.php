<?php

declare(strict_types=1);

namespace App\Actions\Media;

use App\Models\Media;
use App\Services\Media\ImageDerivativeService;

/**
 * Deletes derivatives on the `media_cache` disk only. Callers authorise (spec 05 section 4.1).
 */
class ClearMediaCache
{
    public function __construct(private readonly ImageDerivativeService $derivatives) {}

    public function all(): int
    {
        return $this->derivatives->flushAll();
    }

    public function forMedia(Media $media): int
    {
        return $this->derivatives->flushMedia($media);
    }

    public function forPreset(string $handle): int
    {
        return $this->derivatives->flushPreset($handle);
    }
}
