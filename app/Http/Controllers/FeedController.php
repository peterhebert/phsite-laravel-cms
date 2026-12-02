<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\FeedService;
use App\Support\Feed\FeedRenderer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class FeedController extends Controller
{
    public function __construct(private readonly FeedService $feedService)
    {
    }

    public function rss(Request $request, ?string $locale = null, ?int $indexId = null): Response
    {
        return $this->feed($request, 'rss', $locale, $indexId);
    }

    public function atom(Request $request, ?string $locale = null, ?int $indexId = null): Response
    {
        return $this->feed($request, 'atom', $locale, $indexId);
    }

    private function feed(Request $request, string $format, ?string $locale, ?int $indexId): Response
    {
        $locale = $locale ?? config('app.locale');

        if (! app('languages')->where('code', $locale)->where('is_active', true)->exists()) {
            abort(404);
        }

        $cacheKey = "feed.{$format}.{$locale}." . ($indexId ?? 'site');

        $xml = Cache::remember($cacheKey, 300, function () use ($format, $locale, $indexId) {
            $renderer = new FeedRenderer($this->feedService);
            return $renderer->render($format, $locale, $indexId);
        });

        $etag = md5($xml);
        if ($request->header('If-None-Match') === $etag) {
            return response('', 304, ['ETag' => $etag, 'Cache-Control' => 'public, max-age=300']);
        }

        $contentType = $format === 'rss' ? 'application/rss+xml; charset=UTF-8' : 'application/atom+xml; charset=UTF-8';

        return response($xml, 200, [
            'Content-Type' => $contentType,
            'ETag' => $etag,
            'Cache-Control' => 'public, max-age=300',
            'Last-Modified' => now()->toRfc2822String(),
        ]);
    }
}
