<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasCustomFields;
use App\Models\Contracts\CustomFieldOwner;
use Database\Factories\MediaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

#[Fillable(['media_type_id', 'disk', 'path', 'directory', 'is_external', 'external_url', 'mime_type', 'size_bytes', 'width', 'height', 'focal_x', 'focal_y', 'metadata', 'fields', 'is_published', 'uploaded_by'])]
class Media extends Model implements CustomFieldOwner
{
    /** @use HasFactory<MediaFactory> */
    use HasCustomFields, HasFactory, SoftDeletes;

    protected $table = 'media';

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
     * The only media accessor content uses (spec 03 section 4.5). Phase 3 ships the minimal version:
     * every size resolves to the original URL until the media engine (Phase 5) adds derivatives.
     */
    public function publicUrl(?string $size = null): ?string
    {
        return $this->originalUrl();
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
}
