<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Length in characters (legacy `min_length` semantics), independent of `data_type`.
 * Richtext is measured on its stripped text.
 */
class CharacterLength implements ValidationRule
{
    public function __construct(
        public readonly ?int $min = null,
        public readonly ?int $max = null,
        public readonly ?int $exact = null,
        public readonly bool $stripTags = false,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $length = mb_strlen($this->stripTags ? trim(strip_tags($value)) : $value);

        if ($this->min !== null && $length < $this->min) {
            $fail('cms.validation.length_min')->translate(['min' => $this->min]);
        } elseif ($this->max !== null && $length > $this->max) {
            $fail('cms.validation.length_max')->translate(['max' => $this->max]);
        } elseif ($this->exact !== null && $length !== $this->exact) {
            $fail('cms.validation.length_exact')->translate(['exact' => $this->exact]);
        }
    }
}
