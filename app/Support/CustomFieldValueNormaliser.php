<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\FieldType;
use App\Models\Field;

/**
 * Turns raw submitted values into their storage shape (spec 03 section 3.7 step 4 and 5).
 * Empty values become null (the key is then removed from the JSON).
 */
class CustomFieldValueNormaliser
{
    public function __construct(private readonly RichtextSanitiser $sanitiser) {}

    /**
     * Pre-validation shape: trimmed strings, empty => null, de-duplicated multi lists.
     */
    public function normalise(Field $field, mixed $value): mixed
    {
        if (is_array($value)) {
            if ($field->type === FieldType::List && $field->multiple) {
                $value = array_values(array_unique(array_filter(
                    $value,
                    fn (mixed $item): bool => ! is_string($item) || trim($item) !== '',
                )));
            }

            return $value === [] ? null : $value;
        }

        if (! is_string($value)) {
            return $value;
        }

        if ($field->type === FieldType::Richtext) {
            return trim(strip_tags($value, '<img>')) === '' ? null : $value;
        }

        $value = trim($value);

        if ($field->type === FieldType::Directory && $value === '/') {
            return null;
        }

        return $value === '' ? null : $value;
    }

    /**
     * Post-validation shape: richtext purified, media ids cast to int.
     */
    public function finalise(Field $field, mixed $value): mixed
    {
        return match (true) {
            $value === null => null,
            $field->type === FieldType::Richtext => $this->sanitiser->clean((string) $value),
            $field->type === FieldType::Media => (int) $value,
            default => $value,
        };
    }
}
