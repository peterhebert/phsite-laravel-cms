<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Actions\Media\ClearMediaCache;
use App\Events\ImagePresetsChanged;

class ClearMediaCacheOnPresetsChanged
{
    public function handle(ImagePresetsChanged $event): void
    {
        app(ClearMediaCache::class)->all();
    }
}
