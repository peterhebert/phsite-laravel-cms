<?php

declare(strict_types=1);

namespace App\Rules;

use App\Models\Field;
use App\Models\Language;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ReservedFieldHandle implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $handle = mb_strtolower((string) $value);

        if (in_array($handle, Field::reservedHandles(), true) || in_array($handle, Language::activeCodes(), true)) {
            $fail('cms.validation.reserved_handle')->translate();
        }
    }
}
