<?php

declare(strict_types=1);

namespace App\Rules;

use App\Models\Media;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * For `directory` fields: null / '' (root) or a directory that exists in the media table.
 */
class MediaDirectory implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '' || $value === '/') {
            return;
        }

        if (! is_string($value)
            || in_array('..', explode('/', str_replace('\\', '/', $value)), true)
            || ! Media::query()->where('directory', $value)->exists()) {
            $fail('cms.validation.media_directory')->translate();
        }
    }
}
