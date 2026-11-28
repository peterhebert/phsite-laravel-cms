<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\BlockType;
use App\Models\Content;
use App\Models\ContentTranslation;
use App\Models\Language;
use App\Models\Media;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Pre-resolves the query data a block needs so the Blade views stay logic-free (spec 03 section 4.5).
 * Adds `media`, `alt`, `embed` and `items` keys to a block's stored data.
 */
class ContentBlockResolver
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function resolve(BlockType $type, array $data, string $locale): array
    {
        return match ($type) {
            BlockType::Hero => $data + $this->media($data['image_id'] ?? null, $locale),
            BlockType::MediaEmbed => $data + $this->mediaEmbed($data, $locale),
            BlockType::ContentListing => $data + ['items' => $this->listing($data, $locale)],
            default => $data,
        };
    }

    /**
     * Soft-deleted or unpublished media resolves to nothing; the block still renders.
     *
     * @return array{media: Media|null, alt: string}
     */
    private function media(mixed $id, string $locale): array
    {
        $media = is_numeric($id) ? Media::query()->with('translations')->where('is_published', true)->find((int) $id) : null;

        return ['media' => $media, 'alt' => $media?->altText($locale) ?? ''];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function mediaEmbed(array $data, string $locale): array
    {
        if (($data['source'] ?? null) === 'media') {
            return $this->media($data['media_id'] ?? null, $locale);
        }

        $url = (string) ($data['url'] ?? '');

        return ['media' => null, 'alt' => '', 'embed' => EmbedUrl::iframeSource($url)];
    }

    /**
     * One query per block: published rows in the current and the default locale, grouped so the
     * current locale wins and the default locale fills the gaps.
     *
     * @param  array<string, mixed>  $data
     * @return list<array{title: string, url: string, excerpt: string|null}>
     */
    private function listing(array $data, string $locale): array
    {
        $default = Language::defaultCode();
        $locales = array_values(array_unique([$locale, $default]));
        $limit = max(1, min((int) ($data['limit'] ?? 6), (int) config('cms.blocks.listing_max_items')));
        $order = (string) ($data['order'] ?? 'newest');

        $rows = ContentTranslation::query()
            ->with('content')
            ->published()
            ->whereIn('locale', $locales)
            ->whereHas('content', fn (Builder $content): Builder => $content
                ->where('content_type_id', (int) ($data['content_type_id'] ?? 0))
                ->when($data['tag_id'] ?? null, fn (Builder $q, mixed $tag): Builder => $q->whereHas('tags', fn (Builder $t): Builder => $t->whereKey((int) $tag))))
            ->tap(fn (Builder $query): Builder => $this->orderedBy($query, $order))
            ->limit($limit * count($locales))
            ->get();

        return $this->preferLocale($rows, $locale, $default)
            ->sortBy($this->sorter($order), SORT_REGULAR, $order === 'newest')
            ->take($limit)
            ->map(fn (ContentTranslation $row): array => [
                'title' => $row->title,
                'url' => $this->url($row, $default),
                'excerpt' => ($data['show_excerpt'] ?? false) ? $row->meta_description : null,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  Builder<ContentTranslation>  $query
     * @return Builder<ContentTranslation>
     */
    private function orderedBy(Builder $query, string $order): Builder
    {
        return match ($order) {
            'title' => $query->orderBy('title'),
            'position' => $query->orderBy(Content::query()->select('position')->whereColumn('contents.id', 'content_translations.content_id')),
            default => $query->orderByDesc('published_at')->orderByDesc('id'),
        };
    }

    /**
     * @param  Collection<int, ContentTranslation>  $rows
     * @return Collection<int, ContentTranslation>
     */
    private function preferLocale(Collection $rows, string $locale, string $default): Collection
    {
        return $rows->groupBy('content_id')->map(
            fn (Collection $group): ContentTranslation => $group->firstWhere('locale', $locale) ?? $group->firstWhere('locale', $default) ?? $group->first(),
        )->values();
    }

    private function sorter(string $order): \Closure
    {
        return match ($order) {
            'title' => fn (ContentTranslation $row): string => mb_strtolower($row->title),
            'position' => fn (ContentTranslation $row): int => (int) $row->content->position,
            default => fn (ContentTranslation $row): int => (int) $row->published_at?->getTimestamp(),
        };
    }

    private function url(ContentTranslation $row, string $default): string
    {
        $prefix = $row->locale === $default ? '' : '/'.$row->locale;

        return $prefix.'/'.ltrim((string) $row->path, '/');
    }
}
