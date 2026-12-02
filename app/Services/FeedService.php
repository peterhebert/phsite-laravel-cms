<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ContentTranslation;
use App\Models\SiteSettings;

class FeedService
{
    public function getFeedItems(string $locale, ?int $indexContentId = null): array
    {
        $query = ContentTranslation::query()
            ->withLiveContent()
            ->inLocale($locale)
            ->published()
            ->whereHas('content.type', function ($q) {
                $q->where('in_feed', true);
            });

        if ($indexContentId !== null) {
            $query->whereHas('content', function ($q) use ($indexContentId) {
                $q->where('parent_id', $indexContentId);
            });
        }

        $items = $query->orderBy('published_at', 'desc')
            ->orderBy('id', 'desc')
            ->limit(config('cms.feed.limit', 20))
            ->get();

        return $items->toArray();
    }

    public function getChannelTitle(string $locale): string
    {
        return SiteSettings::get()->field('title', $locale) ?? config('app.name');
    }

    public function getChannelDescription(string $locale): string
    {
        return SiteSettings::get()->field('subtitle', $locale) ?? '';
    }

    public function getChannelCopyright(string $locale): string
    {
        return SiteSettings::get()->field('copyright', $locale) ?? '';
    }

    public function getFeedAuthor(): ?string
    {
        $settings = SiteSettings::get();
        if ($settings->editor_id) {
            return $settings->editor?->name;
        }
        return null;
    }
}