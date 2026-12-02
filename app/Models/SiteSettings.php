<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasCustomFields;
use App\Models\Contracts\CustomFieldOwner;
use App\Support\Media\ImagePreset;
use InvalidArgumentException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Spatie\Translatable\HasTranslations;

#[Fillable(['theme', 'timezone', 'default_locale', 'home_content_id', 'default_content_type_id', 'posts_per_page', 'thumbs_per_page', 'image_sizes', 'webmaster_id', 'editor_id', 'title', 'subtitle', 'keywords', 'fields'])]
class SiteSettings extends Model implements CustomFieldOwner
{
    use HasCustomFields, HasTranslations;

    public const CACHE_KEY = 'site_settings';

    protected $table = 'site_settings';

    /** @var list<string> */
    public array $translatable = ['title', 'subtitle', 'keywords'];

    /**
     * Default image presets (spec 01 §4.4). Seeded once, never overwritten.
     *
     * @return array<string, array{mode: string, width: int, height: int|null}>
     */
    public static function defaultImageSizes(): array
    {
        return [
            'thumb' => ['mode' => 'crop', 'width' => 120, 'height' => 120],
            'small' => ['mode' => 'scale', 'width' => 255, 'height' => null],
            'medium' => ['mode' => 'scale', 'width' => 480, 'height' => null],
            'large' => ['mode' => 'scale', 'width' => 795, 'height' => null],
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::CACHE_KEY));
    }

    /**
     * The single settings row, cached until it is saved or deleted.
     */
    public static function get(): self
    {
        return Cache::rememberForever(self::CACHE_KEY, function (): self {
            $settings = self::query()->firstOrCreate(['id' => 1], self::defaults());

            return $settings->wasRecentlyCreated ? $settings->refresh() : $settings;
        });
    }

    /**
     * Values for a freshly created row (NOT NULL columns without a safe DB default).
     *
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            'default_locale' => Language::query()->default()->value('code') ?? config('app.locale'),
            'image_sizes' => self::defaultImageSizes(),
        ];
    }

    /**
     * Valid presets keyed by handle; malformed stored entries are skipped.
     *
     * @return array<string, ImagePreset>
     */
    public function imagePresets(): array
    {
        $presets = [];

        foreach ((array) $this->image_sizes as $handle => $data) {
            try {
                $presets[(string) $handle] = ImagePreset::fromArray((string) $handle, (array) $data);
            } catch (InvalidArgumentException) {
                continue;
            }
        }

        return $presets;
    }

    public function preset(string $handle): ?ImagePreset
    {
        return $this->imagePresets()[$handle] ?? null;
    }

    /**
     * A custom field value; translatable values are stored as {locale: value}.
     */
    public function field(string $handle, ?string $locale = null): mixed
    {
        $value = ($this->fields ?? [])[$handle] ?? null;

        if (! is_array($value) || array_is_list($value)) {
            return $value;
        }

        return $value[$locale ?? app()->getLocale()] ?? $value[Language::defaultCode()] ?? null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'image_sizes' => 'array',
            'fields' => 'array',
            'posts_per_page' => 'integer',
            'thumbs_per_page' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Content, $this>
     */
    public function homeContent(): BelongsTo
    {
        return $this->belongsTo(Content::class, 'home_content_id');
    }

    /**
     * @return BelongsTo<ContentType, $this>
     */
    public function defaultContentType(): BelongsTo
    {
        return $this->belongsTo(ContentType::class, 'default_content_type_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function webmaster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'webmaster_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'editor_id');
    }

    public function customFieldOwnerType(): string
    {
        return 'site';
    }

    public function customFieldOwnerId(): ?int
    {
        return 1;
    }

    /**
     * @return HasMany<Model, $this>|null
     */
    public function customFieldTranslations(): ?HasMany
    {
        return null;
    }

    public function customFieldLocalesInline(): bool
    {
        return true;
    }
}
