<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * http(s) URL or an app-relative path with a single leading slash.
 * Rejects javascript:, data: and protocol-relative //host links.
 */
class SafeLink implements ValidationRule
{
    public static function isSafe(mixed $value): bool
    {
        if (! is_string($value) || $value === '' || preg_match('/[\x00-\x1F\x7F\s]/', $value) === 1) {
            return false;
        }

        if (str_starts_with($value, '/')) {
            return ! str_starts_with($value, '//') && ! str_contains($value, '\\');
        }

        return preg_match('#^https?://[^/\s]+#i', $value) === 1;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value !== null && $value !== '' && ! self::isSafe($value)) {
            $fail('cms.validation.safe_link')->translate();
        }
    }
}
