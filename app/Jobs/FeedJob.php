<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\SiteSettings;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

class FeedJob implements ShouldQueue
{
    use Queueable;

    /** @var array<string, mixed> */
    public array $data;

    public function __construct(array $data = [])
    {
        $this->data = $data;
    }

    public function handle(): void
    {
        $locales = array_filter([
            SiteSettings::get()->default_locale,
        ]);

        foreach ($locales as $locale) {
            Cache::forget("feed.rss.{$locale}");
            Cache::forget("feed.atom.{$locale}");
        }
    }
}
