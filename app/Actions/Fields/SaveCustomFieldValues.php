<?php

declare(strict_types=1);

namespace App\Actions\Fields;

use App\Models\Contracts\CustomFieldOwner;
use App\Models\FieldAssignment;
use App\Models\Language;
use App\Support\CustomFieldJsonWriter;
use App\Support\CustomFieldValueNormaliser;
use Illuminate\Contracts\Validation\Factory as ValidatorFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Write side of the custom field engine (spec 03 section 3.7).
 *
 * Definitions (rules, required, scope, type) come from the database only; the payload
 * contributes values. Everything is validated before anything is written.
 */
class SaveCustomFieldValues
{
    public function __construct(
        private readonly ValidatorFactory $validators,
        private readonly CustomFieldValueNormaliser $normaliser,
        private readonly CustomFieldJsonWriter $writer,
    ) {}

    /**
     * @param  Model&CustomFieldOwner  $owner  Content | Media | User | SiteSettings
     * @param  array<string, mixed>  $neutralValues  handle => raw value
     * @param  array<string, array<string, mixed>>  $translatableValues  locale => (handle => raw value)
     * @return array{neutral: array<string, mixed>, translations: array<string, array<string, mixed>>}
     *
     * @throws ValidationException
     */
    public function handle(Model&CustomFieldOwner $owner, array $neutralValues, array $translatableValues = [], bool $persist = true): array
    {
        $owner->flushCustomFieldCache();

        $assignments = $owner->assignedFields();
        $localised = $owner->customFieldIsLocalised();
        $inline = $owner->customFieldLocalesInline();

        $neutral = $this->takeNeutral($assignments, $neutralValues, $localised);
        $locales = $this->takeLocales($owner, $assignments, $translatableValues, $localised, $inline);

        $this->validate($assignments, $neutral, $locales, $inline, $localised);

        $result = [
            'neutral' => $this->finalise($assignments, $neutral),
            'translations' => array_map(fn (array $values): array => $this->finalise($assignments, $values), $locales),
        ];

        if ($persist) {
            DB::transaction(fn () => $this->writer->write($owner, $result['neutral'], $result['translations']));
        }

        return $result;
    }

    /**
     * @param  Collection<string, FieldAssignment>  $assignments
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function takeNeutral(Collection $assignments, array $values, bool $localised): array
    {
        $taken = [];

        foreach ($values as $handle => $value) {
            $assignment = $assignments->get($handle);

            if ($assignment === null) {
                continue;
            }

            if ($localised && $assignment->field->translatable) {
                throw $this->wrongScope((string) $handle);
            }

            $taken[$handle] = $this->normaliser->normalise($assignment->field, $value);
        }

        return $taken;
    }

    /**
     * @param  Model&CustomFieldOwner  $owner
     * @param  Collection<string, FieldAssignment>  $assignments
     * @param  array<string, array<string, mixed>>  $translatable
     * @return array<string, array<string, mixed>>
     */
    private function takeLocales(Model&CustomFieldOwner $owner, Collection $assignments, array $translatable, bool $localised, bool $inline): array
    {
        $active = Language::activeCodes();
        $taken = [];

        foreach ($translatable as $locale => $values) {
            if (! in_array($locale, $active, true)) {
                throw ValidationException::withMessages(['locale' => __('cms.validation.inactive_locale', ['locale' => $locale])]);
            }

            if (! $inline && $localised && $owner->customFieldTranslationRows()->get($locale) === null) {
                continue;
            }

            $taken[$locale] = [];

            foreach ($values as $handle => $value) {
                $assignment = $assignments->get($handle);

                if ($assignment === null) {
                    continue;
                }

                if (! $localised || ! $assignment->field->translatable) {
                    throw $this->wrongScope((string) $handle);
                }

                $taken[$locale][$handle] = $this->normaliser->normalise($assignment->field, $value);
            }
        }

        // Owners without translation rows (site) always check the default locale.
        if ($inline && $assignments->contains(fn (FieldAssignment $a): bool => $a->field->translatable)) {
            $taken[Language::defaultCode()] ??= [];
        }

        return $taken;
    }

    /**
     * Rules are rebuilt from the definitions: `required` per assignment, per translation row
     * (default locale only for owners without translation rows). `$localised` is false for users,
     * whose values are always flat.
     *
     * @param  Collection<string, FieldAssignment>  $assignments
     * @param  array<string, mixed>  $neutral
     * @param  array<string, array<string, mixed>>  $locales
     *
     * @throws ValidationException
     */
    private function validate(Collection $assignments, array $neutral, array $locales, bool $inline, bool $localised): void
    {
        $rules = [];
        $names = [];
        $data = ['fields' => [], 'translations' => []];

        foreach ($assignments->filter(fn (FieldAssignment $a): bool => ! ($localised && $a->field->translatable)) as $handle => $assignment) {
            if (! array_key_exists($handle, $neutral) && ! $assignment->required) {
                continue;
            }

            $data['fields'][$handle] = $neutral[$handle] ?? null;
            $rules += $assignment->field->validationRules($assignment->required, "fields.{$handle}");
            $names["fields.{$handle}"] = $assignment->field->localizedLabel();
        }

        foreach ($locales as $locale => $values) {
            foreach ($assignments->filter(fn (FieldAssignment $a): bool => $a->field->translatable) as $handle => $assignment) {
                $required = $assignment->required && (! $inline || $locale === Language::defaultCode());

                if (! array_key_exists($handle, $values) && ! $required) {
                    continue;
                }

                $key = "translations.{$locale}.{$handle}";
                $data['translations'][$locale][$handle] = $values[$handle] ?? null;
                $rules += $assignment->field->validationRules($required, $key);
                $names[$key] = $assignment->field->localizedLabel().' ('.$locale.')';
            }
        }

        $this->validators->make($data, $rules, [], $names)->validate();
    }

    /**
     * @param  Collection<string, FieldAssignment>  $assignments
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function finalise(Collection $assignments, array $values): array
    {
        $clean = [];

        foreach ($values as $handle => $value) {
            $clean[$handle] = $this->normaliser->finalise($assignments->get($handle)->field, $value);
        }

        return $clean;
    }

    private function wrongScope(string $handle): ValidationException
    {
        return ValidationException::withMessages([$handle => __('cms.validation.wrong_scope')]);
    }
}
