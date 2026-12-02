<?php

declare(strict_types=1);

namespace App\Models;

use App\Actions\Media\ClearMediaCache;
use App\Models\Concerns\HasCustomFields;
use App\Services\Media\ImageDerivativeService;
use App\Models\Contracts\CustomFieldOwner;
use Database\Factories\MediaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

#[Fillable(['media_type_id', 'disk', 'path', 'directory', 'is_external', 'external_url', 'mime_type', 'size_bytes', 'width', 'height', 'focal_x', 'focal_y', 'metadata', 'fields', 'is_published', 'uploaded_by'])]
class Media extends Model implements CustomFieldOwner
{
    /** @use HasFactory<MediaFactory> */
    use HasCustomFields, HasFactory, SoftDeletes;

    protected $table = 'media';

    /** @var array<string, mixed> */
    protected $attributes = ['focal_x' => 0.5, 'focal_y' => 0.5];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_external' => 'boolean',
            'is_published' => 'boolean',
            'metadata' => 'array',
            'fields' => 'array',
        ];
    }

    /**
     * Focal point (0..1) as float, stored with 3 decimals.
     *
     * @return Attribute<float, float|int|string>
     */
    protected function focalX(): Attribute
    {
        return $this->focalAttribute();
    }

    /**
     * @return Attribute<float, float|int|string>
     */
    protected function focalY(): Attribute
    {
        return $this->focalAttribute();
    }

    /**
     * @return Attribute<float, float|int|string>
     */
    private function focalAttribute(): Attribute
    {
        return Attribute::make(
            get: fn (mixed $value): float => round((float) $value, 3),
            set: fn (mixed $value): float => round((float) $value, 3),
        );
    }

    /**
     * @return BelongsTo<MediaType, $this>
     */
    public function type(): BelongsTo
    {
        return $this->belongsTo(MediaType::class, 'media_type_id');
    }

    /**
     * @return HasMany<MediaTranslation, $this>
     */
    public function translations(): HasMany
    {
        return $this->hasMany(MediaTranslation::class);
    }

    /**
     * @return BelongsToMany<Content, $this>
     */
    public function contents(): BelongsToMany
    {
        return $this->belongsToMany(Content::class, 'content_media')->withPivot('position');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function customFieldOwnerType(): string
    {
        return 'media_type';
    }

    public function customFieldOwnerId(): ?int
    {
        return $this->media_type_id;
    }

    /**
     * @return HasMany<MediaTranslation, $this>
     */
    public function customFieldTranslations(): HasMany
    {
        return $this->translations();
    }

    /**
     * URL of the original file: the external URL, or the media disk URL.
     */
    public function originalUrl(): ?string
    {
        if ($this->is_external) {
            return $this->external_url;
        }

        return $this->path === null ? null : Storage::disk($this->disk)->url($this->path);
    }

    /**
     * The only media accessor content uses (spec 05 section 3.4): the original for no/`original`/unknown
     * sizes, external media and non-raster files; otherwise the versioned derivative route URL.
     */
    public function publicUrl(?string $size = null): ?string
    {
        if ($size === null || $size === 'original' || $this->is_external || ! $this->isImage()) {
            return $this->originalUrl();
        }

        $preset = SiteSettings::get()->preset($size);

        if ($preset === null) {
            Log::notice('Unknown image size requested, serving the original.', ['media_id' => $this->id, 'size' => $size]);

            return $this->originalUrl();
        }

        $signature = app(ImageDerivativeService::class)->signature($this, $preset);

        return route('media.derivative', ['media' => $this->id, 'size' => $size, 'filename' => $this->filename()]).'?v='.$signature;
    }

    public function isImage(): bool
    {
        return in_array($this->mime_type, (array) config('media.raster_images'), true);
    }

    /**
     * Cosmetic file name used in derivative URLs; never used for filesystem access.
     */
    public function filename(): string
    {
        $source = $this->is_external ? (string) parse_url((string) $this->external_url, PHP_URL_PATH) : (string) $this->path;

        return basename($source) !== '' ? basename($source) : 'media';
    }

    /**
     * @param  Builder<Media>  $query
     * @return Builder<Media>
     */
    public function scopeImages(Builder $query): Builder
    {
        return $query->where('is_external', false)->whereIn('mime_type', (array) config('media.raster_images'));
    }

    protected static function booted(): void
    {
        static::deleted(fn (Media $media) => app(ClearMediaCache::class)->forMedia($media));

        static::updated(function (Media $media): void {
            if ($media->wasChanged(['focal_x', 'focal_y', 'path'])) {
                app(ClearMediaCache::class)->forMedia($media);
            }
        });
    }

    /**
     * Alt text in the requested locale, then the default locale; empty when none.
     */
    public function altText(?string $locale = null): string
    {
        $rows = $this->translations->keyBy('locale');

        foreach ([$locale ?? app()->getLocale(), Language::defaultCode()] as $code) {
            if (filled($rows->get($code)?->alt_text)) {
                return (string) $rows->get($code)->alt_text;
            }
        }

        return '';
    }

    /**
     * Title in the requested locale, then the default locale; falls back to filename.
     */
    public function title(?string $locale = null): string
    {
        $rows = $this->translations->keyBy('locale');

        foreach ([$locale ?? app()->getLocale(), Language::defaultCode()] as $code) {
            if (filled($rows->get($code)?->title)) {
                return (string) $rows->get($code)->title;
            }
        }

        return $this->filename();
    }
}
