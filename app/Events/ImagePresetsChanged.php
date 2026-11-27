<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired after the image presets change. The media engine (spec 05) listens to this
 * and flushes derivatives (ClearMediaCache::all()).
 */
class ImagePresetsChanged
{
    use Dispatchable;
}
