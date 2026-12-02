<?php

declare(strict_types=1);

namespace App\Support\Feed;

use App\Models\SiteSettings;
use App\Services\FeedService;
use Illuminate\Support\Facades\URL;

class FeedRenderer
{
    public function __construct(private readonly FeedService $feedService)
    {
    }

    public function render(string $format, string $locale, ?int $indexId = null): string
    {
        $items = $this->feedService->getFeedItems($locale, $indexId);
        $settings = SiteSettings::get();

        $channelTitle = $this->getChannelTitle($settings, $locale, $indexId);
        $channelDescription = $this->getChannelDescription($settings, $locale);
        $channelLink = $this->getChannelLink($locale, $indexId);
        $channelLanguage = $locale;
        $copyright = $this->getCopyright($settings, $locale);
        $authorName = $this->getFeedAuthor($settings);
        $selfLink = $this->getSelfLink($format, $locale, $indexId);

        if ($format === 'rss') {
            return $this->renderRss($items, $channelTitle, $channelDescription, $channelLink, $channelLanguage, $copyright, $authorName, $selfLink);
        }
        return $this->renderAtom($items, $channelTitle, $channelDescription, $channelLink, $channelLanguage, $copyright, $authorName, $selfLink);
    }

    private function getChannelTitle(SiteSettings $settings, string $locale, ?int $indexId): string
    {
        if ($indexId !== null) {
            $indexContent = \App\Models\Content::with('translation')->find($indexId);
            if ($indexContent) {
                return $indexContent->translationFor($locale)?->title ?? $settings->field('title', $locale) ?? config('app.name');
            }
        }
        return $settings->field('title', $locale) ?? config('app.name');
    }

    private function getChannelDescription(SiteSettings $settings, string $locale): string
    {
        return $settings->field('subtitle', $locale) ?? '';
    }

    private function getChannelLink(string $locale, ?int $indexId): string
    {
        if ($indexId !== null) {
            $indexContent = \App\Models\Content::with('translation')->find($indexId);
            if ($indexContent) {
                return $indexContent->urlFor($locale) ?? URL::to("/{$locale}");
            }
        }
        return URL::to("/{$locale}");
    }

    private function getCopyright(SiteSettings $settings, string $locale): string
    {
        return $settings->field('copyright', $locale) ?? '';
    }

    private function getFeedAuthor(SiteSettings $settings): ?string
    {
        if ($settings->editor_id) {
            return $settings->editor?->name;
        }
        return null;
    }

    private function getSelfLink(string $format, string $locale, ?int $indexId): string
    {
        if ($indexId !== null) {
            return URL::to("/feed/{$format}/{$locale}/{$indexId}");
        }
        return URL::to("/feed/{$format}/{$locale}");
    }

    private function renderRss(array $items, string $channelTitle, string $channelDescription, string $channelLink, string $channelLanguage, string $copyright, ?string $authorName, string $selfLink): string
    {
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $dom->formatOutput = true;

        $rss = $dom->createElement('rss');
        $rss->setAttribute('version', '2.0');
        $rss->setAttribute('xmlns:dc', 'http://purl.org/dc/elements/1.1/');
        $rss->setAttribute('xmlns:atom', 'http://www.w3.org/2005/Atom');
        $dom->appendChild($rss);

        $channel = $dom->createElement('channel');
        $rss->appendChild($channel);

        $channel->appendChild($dom->createElement('title', $channelTitle));
        $channel->appendChild($dom->createElement('link', $channelLink));
        $channel->appendChild($dom->createElement('description', $channelDescription));
        $channel->appendChild($dom->createElement('language', $channelLanguage));
        $channel->appendChild($dom->createElement('lastBuildDate', now()->format('r')));

        if ($copyright) {
            $channel->appendChild($dom->createElement('copyright', $copyright));
        }
        if ($authorName) {
            $channel->appendChild($dom->createElement('dc:creator', $authorName));
        }

        $atomLink = $dom->createElement('atom:link');
        $atomLink->setAttribute('href', $selfLink);
        $atomLink->setAttribute('rel', 'self');
        $atomLink->setAttribute('type', 'application/rss+xml');
        $channel->appendChild($atomLink);

        foreach ($items as $item) {
            $itemEl = $dom->createElement('item');
            $channel->appendChild($itemEl);
            $itemEl->appendChild($dom->createElement('title', $this->sanitizeXml($item['title'])));
            $itemEl->appendChild($dom->createElement('link', $item['url']));
            $itemEl->appendChild($dom->createElement('guid', $item['url']));
            $itemEl->lastChild->setAttribute('isPermaLink', 'true');
            $itemEl->appendChild($dom->createElement('pubDate', $item['published_at']));
            if ($authorName) {
                $itemEl->appendChild($dom->createElement('dc:creator', $authorName));
            }
            $description = $item['meta_description'] ?? '';
            $itemEl->appendChild($dom->createElement('description', $this->sanitizeXml($description)));
            $contentEncoded = $dom->createElement('content:encoded');
            $contentEncoded->appendChild($dom->createCDATASection($item['body_html'] ?? ''));
            $itemEl->appendChild($contentEncoded);
            if (! empty($item['enclosure'])) {
                $enclosure = $dom->createElement('enclosure');
                $enclosure->setAttribute('url', $item['enclosure']['url']);
                $enclosure->setAttribute('type', $item['enclosure']['type']);
                $enclosure->setAttribute('length', (string) $item['enclosure']['length']);
                $itemEl->appendChild($enclosure);
            }
        }
        return $dom->saveXML();
    }

    private function renderAtom(array $items, string $channelTitle, string $channelDescription, string $channelLink, string $channelLanguage, string $copyright, ?string $authorName, string $selfLink): string
    {
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $dom->formatOutput = true;

        $feed = $dom->createElement('feed');
        $feed->setAttribute('xmlns', 'http://www.w3.org/2005/Atom');
        $feed->setAttribute('xml:lang', $channelLanguage);
        $dom->appendChild($feed);

        $feed->appendChild($dom->createElement('title', $channelTitle));
        $feed->appendChild($dom->createElement('id', $channelLink));
        $feed->appendChild($dom->createElement('updated', now()->toAtomString()));

        $selfLinkEl = $dom->createElement('link');
        $selfLinkEl->setAttribute('href', $selfLink);
        $selfLinkEl->setAttribute('rel', 'self');
        $selfLinkEl->setAttribute('type', 'application/atom+xml');
        $feed->appendChild($selfLinkEl);

        $alternateLink = $dom->createElement('link');
        $alternateLink->setAttribute('href', $channelLink);
        $alternateLink->setAttribute('rel', 'alternate');
        $alternateLink->setAttribute('type', 'text/html');
        $feed->appendChild($alternateLink);

        if ($authorName) {
            $author = $dom->createElement('author');
            $author->appendChild($dom->createElement('name', $authorName));
            $feed->appendChild($author);
        }
        if ($copyright) {
            $feed->appendChild($dom->createElement('rights', $copyright));
        }

        foreach ($items as $item) {
            $entry = $dom->createElement('entry');
            $feed->appendChild($entry);
            $entry->appendChild($dom->createElement('title', $this->sanitizeXml($item['title'])));
            $entry->appendChild($dom->createElement('id', $item['url']));
            $entry->appendChild($dom->createElement('updated', $item['updated_at'] ?? $item['published_at']));
            $entry->appendChild($dom->createElement('published', $item['published_at']));
            $link = $dom->createElement('link');
            $link->setAttribute('href', $item['url']);
            $link->setAttribute('rel', 'alternate');
            $link->setAttribute('type', 'text/html');
            $entry->appendChild($link);
            $entry->appendChild($dom->createElement('summary', $this->sanitizeXml($item['meta_description'] ?? '')));
            $content = $dom->createElement('content', $item['body_html'] ?? '');
            $content->setAttribute('type', 'html');
            $entry->appendChild($content);
            if ($authorName) {
                $author = $dom->createElement('author');
                $author->appendChild($dom->createElement('name', $authorName));
                $entry->appendChild($author);
            }
            if (! empty($item['enclosures'])) {
                foreach ($item['enclosures'] as $enc) {
                    $enclosure = $dom->createElement('link');
                    $enclosure->setAttribute('href', $enc['url']);
                    $enclosure->setAttribute('rel', 'enclosure');
                    $enclosure->setAttribute('type', $enc['type']);
                    $enclosure->setAttribute('length', (string) $enc['length']);
                    $entry->appendChild($enclosure);
                }
            }
        }
        return $dom->saveXML();
    }

    private function sanitizeXml(string $text): string
    {
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text);
        $text = str_replace(']]>', ']]&gt;', $text);
        return $text;
    }
}
