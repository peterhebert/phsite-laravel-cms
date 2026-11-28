<?php

declare(strict_types=1);

namespace App\Support;

use App\Exceptions\ReservedSlugException;
use App\Models\ContentTranslation;
use App\Models\Language;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Slug generation, forbidden-word checks and sibling-collision suffixes (spec 04 section 4.3).
 */
class ContentSlug
{
    private const PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    private const MAX_PATH_LENGTH = 700;

    private const MAX_SUFFIX = 100;

    /**
     * An explicit slug wins, then the stored one; only a new translation derives one from its title.
     *
     * @return array{0: string, 1: bool} slug and whether it was generated
     *
     * @throws ValidationException
     */
    public function resolve(?ContentTranslation $existing, ?string $typed, ?string $title, string $locale): array
    {
        $typed = trim((string) $typed);

        if ($typed !== '') {
            return [$typed, false];
        }

        if ($existing !== null) {
            return [$existing->slug, false];
        }

        $slug = Str::slug((string) $title, '-', $locale);

        if ($slug === '') {
            throw $this->error($locale, 'slug_required');
        }

        return [$slug, true];
    }

    /**
     * `p{n}`, `view` and every language code are forbidden at any depth; reserved words only at the root.
     *
     * @throws ValidationException
     * @throws ReservedSlugException
     */
    public function assertAllowed(string $slug, bool $isRoot, string $locale): void
    {
        $valid = preg_match(self::PATTERN, $slug) === 1
            && strlen($slug) <= 255
            && preg_match('/^p[0-9]+$/', $slug) !== 1
            && $slug !== 'view'
            && ! in_array($slug, Language::query()->pluck('code')->all(), true);

        if (! $valid) {
            throw $this->error($locale, 'slug_invalid');
        }

        if ($isRoot && in_array($slug, (array) config('cms.reserved_slugs'), true)) {
            throw new ReservedSlugException;
        }
    }

    /**
     * @return array{0: string, 1: string} the free slug and its full path; generated slugs get -2, -3 on collisions
     *
     * @throws ValidationException
     */
    public function available(?ContentTranslation $existing, string $locale, string $slug, ?string $parentPath, bool $generated): array
    {
        $prefix = $parentPath === null ? '' : $parentPath.'/';

        for ($n = 1; $n <= self::MAX_SUFFIX; $n++) {
            $candidate = $n === 1 ? $slug : "{$slug}-{$n}";
            $path = $prefix.$candidate;

            if (strlen($path) > self::MAX_PATH_LENGTH) {
                throw $this->error($locale, 'path_too_long');
            }

            $taken = ContentTranslation::query()->where('locale', $locale)->where('path', $path)
                ->when($existing !== null, fn ($query) => $query->whereKeyNot($existing?->getKey()))->exists();

            if (! $taken) {
                return [$candidate, $path];
            }

            if (! $generated) {
                break;
            }
        }

        throw $this->error($locale, 'slug_taken');
    }

    private function error(string $locale, string $key): ValidationException
    {
        return ValidationException::withMessages(["translations.{$locale}.slug" => __("cms.content.{$key}")]);
    }
}
