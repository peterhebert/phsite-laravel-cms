<?php

declare(strict_types=1);

use App\Models\SiteSettings;
use Illuminate\Support\Facades\Cache;

class FeedLinks
{
    public function __construct(private readonly SiteSettings $settings)
    {
    }

    public function links(): array
    {
        return [
            'feed' => '/feed/rss',
            'feed/atom' => '/feed/atom',
            'search' => '/search',
            'tag' => '/tag/{slug}',
        ];
    }
}
