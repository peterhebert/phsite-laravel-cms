<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\LanguageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Intl\Languages;

#[Fillable(['code', 'is_default', 'is_active', 'position'])]
class Language extends Model
{
    /** @use HasFactory<LanguageFactory> */
    use HasFactory;

    public const CACHE_DEFAULT = 'languages.default';

    public const CACHE_ACTIVE = 'languages.active';

    protected static function booted(): void
    {
        static::saved(fn () => self::flushCache());
        static::deleted(fn () => self::flushCache());
    }

    public static function flushCache(): void
    {
        Cache::forget(self::CACHE_DEFAULT);
        Cache::forget(self::CACHE_ACTIVE);
    }

    public static function defaultCode(): string
    {
        return Cache::rememberForever(
            self::CACHE_DEFAULT,
            fn (): string => (string) (self::query()->default()->value('code') ?? config('app.locale')),
        );
    }

    /**
     * @return list<string>
     */
    public static function activeCodes(): array
    {
        return Cache::rememberForever(
            self::CACHE_ACTIVE,
            fn (): array => self::query()->active()->pluck('code')->all(),
        );
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'position' => 'integer',
        ];
    }

    /**
     * @param  Builder<Language>  $query
     * @return Builder<Language>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('position');
    }

    /**
     * @param  Builder<Language>  $query
     * @return Builder<Language>
     */
    public function scopeDefault(Builder $query): Builder
    {
        return $query->where('is_default', true);
    }

    /**
     * Human readable language name (from symfony/intl, never stored).
     */
    public function name(?string $inLocale = null): string
    {
        return Languages::getName($this->code, $inLocale ?? app()->getLocale());
    }

    public function nativeName(): string
    {
        return Languages::getName($this->code, $this->code);
    }

    /**
     * Referenced by translations, users or the site's default locale.
     */
    public function isInUse(): bool
    {
        foreach (['content_translations', 'media_translations', 'users'] as $table) {
            if (DB::table($table)->where('locale', $this->code)->exists()) {
                return true;
            }
        }

        return DB::table('site_settings')->where('default_locale', $this->code)->exists();
    }
}
