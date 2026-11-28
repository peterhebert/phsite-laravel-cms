<?php

declare(strict_types=1);

namespace App\Actions\Content;

use App\Exceptions\MissingParentTranslationException;
use App\Models\Content;
use App\Models\ContentTranslation;
use App\Support\ContentRedirects;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RebuildContentPaths
{
    private const MAX_PATH_LENGTH = 700;

    public function __construct(private readonly ContentRedirects $redirects) {}

    /**
     * Recompute the materialised path of a content and all its descendants (parents first) in one transaction,
     * writing a 301 row for every old path. Returns the number of rewritten paths.
     *
     * @throws MissingParentTranslationException
     * @throws ValidationException
     */
    public function handle(Content $content, ?string $locale = null): int
    {
        return DB::transaction(function () use ($content, $locale): int {
            $changes = $this->plan($content, $locale);

            foreach ($changes as ['translation' => $translation, 'path' => $path]) {
                $this->redirects->record($translation->locale, $translation->path, $translation->content_id);
                $translation->update(['path' => $path]);
                $this->redirects->forgetLive($translation->locale, $path);
            }

            return count($changes);
        });
    }

    /**
     * How many paths a rebuild would rewrite; nothing is written.
     */
    public function preview(Content $content, ?string $locale = null): int
    {
        return count($this->plan($content, $locale));
    }

    /**
     * @return list<array{translation: ContentTranslation, path: string}>
     */
    private function plan(Content $content, ?string $locale): array
    {
        $ids = [$content->id, ...$content->descendantIds()];
        $parents = Content::withTrashed()->whereIn('id', $ids)->pluck('parent_id', 'id')->all();
        $byLocale = ContentTranslation::query()
            ->whereIn('content_id', $ids)
            ->when($locale !== null, fn ($query) => $query->where('locale', $locale))
            ->get()
            ->groupBy('locale');

        $changes = [];

        foreach ($byLocale as $loc => $rows) {
            $byContent = $rows->keyBy('content_id');
            $paths = [];

            foreach ($ids as $id) {
                $translation = $byContent->get($id);

                if ($translation === null) {
                    continue;
                }

                $prefix = $id === $content->id
                    ? $this->rootPrefix($content, (string) $loc)
                    : ($paths[$parents[$id]] ?? throw new MissingParentTranslationException((string) $loc));

                $path = $prefix === '' ? $translation->slug : $prefix.'/'.$translation->slug;
                $paths[$id] = $path;
                $this->assertAvailable((string) $loc, $path, $ids);

                if ($path !== $translation->path) {
                    $changes[] = ['translation' => $translation, 'path' => $path];
                }
            }
        }

        return $changes;
    }

    private function rootPrefix(Content $content, string $locale): string
    {
        if ($content->parent_id === null) {
            return '';
        }

        return ContentTranslation::query()->where('content_id', $content->parent_id)->where('locale', $locale)->value('path')
            ?? throw new MissingParentTranslationException($locale);
    }

    /**
     * @param  list<int>  $subtreeIds
     */
    private function assertAvailable(string $locale, string $path, array $subtreeIds): void
    {
        if (strlen($path) > self::MAX_PATH_LENGTH) {
            throw ValidationException::withMessages(['slug' => __('cms.content.path_too_long')]);
        }

        $taken = ContentTranslation::query()->where('locale', $locale)->where('path', $path)
            ->whereNotIn('content_id', $subtreeIds)->exists();

        if ($taken) {
            throw ValidationException::withMessages(['slug' => __('cms.content.slug_taken')]);
        }
    }
}
