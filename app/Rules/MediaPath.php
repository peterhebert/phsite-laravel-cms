<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Storage;

/**
 * For `path_dir` / `path_file` data types: a relative path that exists on the media disk.
 */
class MediaPath implements ValidationRule
{
    public function __construct(public readonly bool $directory = false) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $disk = Storage::disk('media');

        $valid = ! str_starts_with($value, '/')
            && ! in_array('..', explode('/', str_replace('\\', '/', $value)), true)
            && ($this->directory ? $disk->directoryExists($value) : $disk->fileExists($value));

        if (! $valid) {
            $fail('cms.validation.media_path')->translate();
        }
    }
}
