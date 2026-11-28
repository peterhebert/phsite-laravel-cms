<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Turns a video URL into a safe iframe `src` (spec 03 section 4.5). Only hosts listed in
 * `cms.embed_hosts` can embed; anything else stays a plain link.
 */
class EmbedUrl
{
    /**
     * @return string|null the embeddable URL, or null when the URL must render as a plain link
     */
    public static function iframeSource(string $url): ?string
    {
        $parts = parse_url($url);

        if (! is_array($parts) || ($parts['scheme'] ?? null) !== 'https' || ! isset($parts['host'])) {
            return null;
        }

        $host = strtolower($parts['host']);

        if (! in_array($host, array_map('strtolower', (array) config('cms.embed_hosts')), true)) {
            return null;
        }

        $path = $parts['path'] ?? '';

        return match (true) {
            $host === 'youtu.be' => self::youtube(ltrim($path, '/')),
            str_ends_with($host, 'youtube.com') => self::youtube(self::youtubeId($path, $parts['query'] ?? '')),
            str_ends_with($host, 'vimeo.com') => self::vimeo($path),
            default => null,
        };
    }

    private static function youtubeId(string $path, string $query): string
    {
        parse_str($query, $params);

        if (is_string($params['v'] ?? null)) {
            return $params['v'];
        }

        return preg_match('#^/(?:embed|shorts|live)/([^/]+)#', $path, $match) === 1 ? $match[1] : '';
    }

    private static function youtube(string $id): ?string
    {
        return preg_match('/^[A-Za-z0-9_-]{6,20}$/', $id) === 1 ? "https://www.youtube.com/embed/{$id}" : null;
    }

    private static function vimeo(string $path): ?string
    {
        return preg_match('#^/(?:video/)?(\\d+)$#', $path, $match) === 1 ? "https://player.vimeo.com/video/{$match[1]}" : null;
    }
}
