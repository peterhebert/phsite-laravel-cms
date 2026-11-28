<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Models\Media;
use Filament\Forms\Components\Select;
use Illuminate\Database\Eloquent\Builder;

/**
 * Searchable picker over all non-trashed media (spec 03 section 3.5); value = media id.
 */
class MediaSelect
{
    public static function make(string $name, bool $imagesOnly = false): Select
    {
        return Select::make($name)
            ->searchable()
            ->getSearchResultsUsing(fn (string $search): array => Media::query()
                ->when($imagesOnly, fn (Builder $query): Builder => $query->where('mime_type', 'like', 'image/%'))
                ->where('path', 'like', '%'.addcslashes($search, '%_\\').'%')
                ->orderBy('path')
                ->limit(50)
                ->get()
                ->mapWithKeys(fn (Media $media): array => [$media->id => basename((string) ($media->path ?? $media->external_url))])
                ->all())
            ->getOptionLabelUsing(fn (mixed $value): ?string => ($media = Media::query()->find($value)) === null
                ? null
                : basename((string) ($media->path ?? $media->external_url)));
    }
}
