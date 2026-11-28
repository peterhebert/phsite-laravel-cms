<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Cache;

/**
 * Navigation cache owner. Slice B only needs invalidation; the tree builders arrive with the public theme.
 */
class NavTree
{
    public const VERSION_KEY = 'nav.version';

    /**
     * Bump the cache version so every `nav.{version}.{locale}` entry is orphaned (works without cache tags).
     */
    public function flush(): void
    {
        Cache::forever(self::VERSION_KEY, hrtime(true));
    }
}
