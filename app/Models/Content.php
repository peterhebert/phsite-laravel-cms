<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasCustomFields;
use App\Models\Contracts\CustomFieldOwner;
use App\Services\NavTree;
use App\Support\ContentUrl;
use Database\Factories\ContentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['content_type_id', 'parent_id', 'user_id', 'position', 'show_in_nav', 'fields'])]
class Content extends Model implements CustomFieldOwner
{
    /** @use HasFactory<ContentFactory> */
    use HasCustomFields, HasFactory, SoftDeletes;

    protected static function booted(): void
    {
        $flush = static fn () => app(NavTree::class)->flush();

        static::saved($flush);
        static::deleted($flush);
        static::restored($flush);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fields' => 'array',
            'show_in_nav' => 'boolean',
            'position' => 'integer',
        ];
    }

    /**
     * @param  Builder<Content>  $query
     * @return Builder<Content>
     */
    public function scopeRoots(Builder $query): Builder
    {
        return $query->whereNull($query->qualifyColumn('parent_id'));
    }

    /**
     * Parents from the closest upwards. Uses a visited set and the configured depth cap, so corrupt data never loops.
     *
     * @return Collection<int, Content>
     */
    public function ancestors(): Collection
    {
        $chain = new Collection;
        $visited = [$this->getKey() => true];
        $limit = (int) config('cms.content.max_depth');
        $next = $this->parent_id;

        while ($next !== null && ! isset($visited[$next]) && $chain->count() < $limit) {
            $parent = self::withTrashed()->find($next);

            if ($parent === null) {
                break;
            }

            $visited[$next] = true;
            $chain->push($parent);
            $next = $parent->parent_id;
        }

        return $chain;
    }

    public function isDescendantOf(Content $other): bool
    {
        return $this->ancestors()->contains(fn (Content $ancestor): bool => $ancestor->is($other));
    }

    /**
     * Breadth-first ids of every descendant (trashed included), parents before children, depth capped.
     *
     * @return list<int>
     */
    public function descendantIds(): array
    {
        $ids = [];
        $frontier = [$this->getKey()];
        $seen = [$this->getKey() => true];

        for ($level = 0; $frontier !== [] && $level < (int) config('cms.content.max_depth'); $level++) {
            $next = [];

            foreach (self::withTrashed()->whereIn('parent_id', $frontier)->orderBy('position')->orderBy('id')->pluck('id') as $id) {
                if (! isset($seen[$id])) {
                    $seen[$id] = true;
                    $next[] = $id;
                }
            }

            $ids = [...$ids, ...$next];
            $frontier = $next;
        }

        return $ids;
    }

    public function translationFor(string $locale): ?ContentTranslation
    {
        return $this->translations->firstWhere('locale', $locale);
    }

    public function urlFor(string $locale): ?string
    {
        $translation = $this->translationFor($locale);

        return $translation === null ? null : ContentUrl::forTranslation($translation);
    }

    /**
     * @return BelongsTo<ContentType, $this>
     */
    public function type(): BelongsTo
    {
        return $this->belongsTo(ContentType::class, 'content_type_id');
    }

    /**
     * @return BelongsTo<Content, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<Content, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('position');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return HasMany<ContentTranslation, $this>
     */
    public function translations(): HasMany
    {
        return $this->hasMany(ContentTranslation::class);
    }

    /**
     * @return HasOne<ContentTranslation, $this>
     */
    public function translation(?string $locale = null): HasOne
    {
        return $this->hasOne(ContentTranslation::class)->where('locale', $locale ?? app()->getLocale());
    }

    /**
     * @return BelongsToMany<Tag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'content_tag');
    }

    /**
     * @return BelongsToMany<Media, $this>
     */
    public function media(): BelongsToMany
    {
        return $this->belongsToMany(Media::class, 'content_media')
            ->withPivot('position')
            ->orderByPivot('position');
    }

    /**
     * @return HasMany<ContentRedirect, $this>
     */
    public function redirects(): HasMany
    {
        return $this->hasMany(ContentRedirect::class);
    }

    /**
     * @param  Builder<Content>  $query
     * @return Builder<Content>
     */
    public function scopePublishedIn(Builder $query, string $locale): Builder
    {
        return $query->whereHas('translations', function (Builder $q) use ($locale): void {
            $q->where('locale', $locale)->published();
        });
    }

    public function customFieldOwnerType(): string
    {
        return 'content_type';
    }

    public function customFieldOwnerId(): ?int
    {
        return $this->content_type_id;
    }

    /**
     * @return HasMany<ContentTranslation, $this>
     */
    public function customFieldTranslations(): HasMany
    {
        return $this->translations();
    }
}
