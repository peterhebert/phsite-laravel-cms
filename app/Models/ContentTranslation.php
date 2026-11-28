<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PublicationState;
use App\Enums\PublishStatus;
use App\Services\NavTree;
use App\Support\ContentUrl;
use Carbon\CarbonInterface;
use Database\Factories\ContentTranslationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * `search_text` is derived (spec 06): hidden, never mass assignable, never printed.
 */
#[Fillable(['content_id', 'locale', 'title', 'subtitle', 'slug', 'path', 'meta_description', 'status', 'published_at', 'expires_at', 'fields', 'content_blocks'])]
#[Hidden(['search_text'])]
class ContentTranslation extends Model
{
    /** @use HasFactory<ContentTranslationFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        $flush = static fn () => app(NavTree::class)->flush();

        static::saved($flush);
        static::deleted($flush);
    }

    public function url(): string
    {
        return ContentUrl::forTranslation($this);
    }

    /**
     * @param  Builder<ContentTranslation>  $query
     * @return Builder<ContentTranslation>
     */
    public function scopeInLocale(Builder $query, string $locale): Builder
    {
        return $query->where($query->qualifyColumn('locale'), $locale);
    }

    /**
     * Only translations whose content is not trashed. Public queries chain `published()->withLiveContent()`.
     *
     * @param  Builder<ContentTranslation>  $query
     * @return Builder<ContentTranslation>
     */
    public function scopeWithLiveContent(Builder $query): Builder
    {
        return $query->whereHas('content');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PublishStatus::class,
            'published_at' => 'datetime',
            'expires_at' => 'datetime',
            'fields' => 'array',
            'content_blocks' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Content, $this>
     */
    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }

    /**
     * @return BelongsTo<Language, $this>
     */
    public function language(): BelongsTo
    {
        return $this->belongsTo(Language::class, 'locale', 'code');
    }

    /**
     * The single definition of "publicly visible" (spec 01 §2.5).
     * published_at is inclusive, expires_at is exclusive, drafts never show.
     *
     * @param  Builder<ContentTranslation>  $query
     * @return Builder<ContentTranslation>
     */
    public function scopePublished(Builder $query, ?CarbonInterface $at = null): Builder
    {
        $at ??= now();

        return $query
            ->where($query->qualifyColumn('status'), PublishStatus::Published->value)
            ->where(function (Builder $q) use ($at): void {
                $q->whereNull($q->qualifyColumn('published_at'))
                    ->orWhere($q->qualifyColumn('published_at'), '<=', $at);
            })
            ->where(function (Builder $q) use ($at): void {
                $q->whereNull($q->qualifyColumn('expires_at'))
                    ->orWhere($q->qualifyColumn('expires_at'), '>', $at);
            });
    }

    public function isPublished(?CarbonInterface $at = null): bool
    {
        return $this->publicationState($at) === PublicationState::Live;
    }

    /**
     * Derived from the same columns as scopePublished(); the two must always agree.
     */
    public function publicationState(?CarbonInterface $at = null): PublicationState
    {
        $at ??= now();

        if ($this->status !== PublishStatus::Published) {
            return PublicationState::Draft;
        }

        if ($this->published_at !== null && $this->published_at->greaterThan($at)) {
            return PublicationState::Scheduled;
        }

        if ($this->expires_at !== null && $this->expires_at->lessThanOrEqualTo($at)) {
            return PublicationState::Expired;
        }

        return PublicationState::Live;
    }
}
