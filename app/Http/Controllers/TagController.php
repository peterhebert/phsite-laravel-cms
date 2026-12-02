<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ContentTranslation;
use App\Models\Tag;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class TagController extends Controller
{
    public function index(Request $request, string $slug)
    {
        $locale = app()->getLocale();

        $tag = Tag::where('slug', $slug)->firstOrFail();

        $name = $tag->getTranslation('name', $locale)
            ?? $tag->getTranslation('name', config('app.locale'))
            ?? $tag->slug;

        $contents = ContentTranslation::query()
            ->withLiveContent()
            ->published($locale)
            ->inLocale($locale)
            ->whereHas('tags', function ($q) use ($tag) {
                $q->where('content_tag.tag_id', $tag->id);
            })
            ->orderBy('published_at', 'desc')
            ->orderBy('id', 'desc')
            ->paginate(config('cms.content.posts_per_page', 10))
            ->withQueryString();

        return view('theme::content.tag', [
            'tag' => $tag,
            'name' => $name,
            'contents' => $contents,
            'locale' => $locale,
        ]);
    }
}
