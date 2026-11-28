<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Contracts\CustomFieldOwner;
use Illuminate\Database\Eloquent\Model;

/**
 * Merges validated values into the owning JSON columns (spec 03 section 3.7 step 6).
 * Never replaces a whole column: orphan keys survive, null removes the key.
 */
class CustomFieldJsonWriter
{
    /**
     * @param  Model&CustomFieldOwner  $owner
     * @param  array<string, mixed>  $neutral
     * @param  array<string, array<string, mixed>>  $translations  locale => handle => value
     */
    public function write(Model $owner, array $neutral, array $translations): void
    {
        if ($owner->customFieldLocalesInline()) {
            $this->writeInline($owner, $neutral, $translations);

            return;
        }

        if ($neutral !== []) {
            $owner->setAttribute('fields', $this->merge((array) ($owner->getAttribute('fields') ?? []), $neutral));
            $owner->save();
        }

        $rows = $owner->customFieldTranslationRows();

        foreach ($translations as $locale => $values) {
            $row = $rows->get($locale);

            if ($row === null || $values === []) {
                continue;
            }

            $row->setAttribute('fields', $this->merge((array) ($row->getAttribute('fields') ?? []), $values));
            $row->save();
        }
    }

    /**
     * Site settings keep `fields.{handle}.{locale}` for translatable values.
     *
     * @param  Model&CustomFieldOwner  $owner
     * @param  array<string, mixed>  $neutral
     * @param  array<string, array<string, mixed>>  $translations
     */
    private function writeInline(Model $owner, array $neutral, array $translations): void
    {
        $fields = $this->merge((array) ($owner->getAttribute('fields') ?? []), $neutral);

        foreach ($translations as $locale => $values) {
            foreach ($values as $handle => $value) {
                $current = $fields[$handle] ?? null;
                $perLocale = is_array($current) && ! array_is_list($current) ? $current : [];
                $perLocale = $this->merge($perLocale, [$locale => $value]);

                if ($perLocale === []) {
                    unset($fields[$handle]);
                } else {
                    $fields[$handle] = $perLocale;
                }
            }
        }

        $owner->setAttribute('fields', $fields);
        $owner->save();
    }

    /**
     * @param  array<string, mixed>  $existing
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function merge(array $existing, array $values): array
    {
        foreach ($values as $key => $value) {
            if ($value === null) {
                unset($existing[$key]);
            } else {
                $existing[$key] = $value;
            }
        }

        return $existing;
    }
}
