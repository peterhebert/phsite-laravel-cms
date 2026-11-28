<?php

declare(strict_types=1);

namespace App\Rules;

use App\Enums\FieldDataType;
use App\Enums\FieldType;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validates a `fields.rules` object against the field's type (spec 03 section 3.1).
 */
class FieldRulesDefinition implements ValidationRule
{
    public function __construct(public readonly FieldType $type) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === []) {
            return;
        }

        if (! is_array($value)) {
            $fail('cms.validation.rules_definition')->translate();

            return;
        }

        $dataType = $this->filled($value, 'data_type');
        $min = $this->filled($value, 'min');
        $max = $this->filled($value, 'max');
        $exact = $this->filled($value, 'exact');

        $invalid = ($dataType !== null && (! $this->type->supportsDataType() || FieldDataType::tryFrom((string) $dataType) === null))
            || (($min !== null || $max !== null || $exact !== null) && ! $this->type->supportsLength())
            || ($exact !== null && ($min !== null || $max !== null))
            || ($min !== null && $max !== null && (int) $min > (int) $max)
            || array_diff(array_keys($value), ['data_type', 'min', 'max', 'exact']) !== [];

        if ($invalid) {
            $fail('cms.validation.rules_definition')->translate();
        }
    }

    /**
     * @param  array<string, mixed>  $rules
     */
    private function filled(array $rules, string $key): mixed
    {
        $value = $rules[$key] ?? null;

        return $value === null || $value === '' ? null : $value;
    }
}
