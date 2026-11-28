<?php

declare(strict_types=1);

namespace App\Actions\Fields;

use App\Enums\FieldType;
use App\Models\Field;
use App\Models\Language;
use App\Rules\FieldRulesDefinition;
use App\Rules\ReservedFieldHandle;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SaveField
{
    private const LOCKED = ['type', 'translatable', 'multiple', 'option_list_id'];

    /**
     * Create or update a field definition (spec 03 sections 3.1 and 3.4).
     * `handle` is immutable; type, translatable, multiple and option_list_id are
     * ignored while the field has assignments.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function handle(?Field $field, array $data): Field
    {
        Gate::authorize('manage-structure');

        $locked = $field?->isLocked() ?? false;

        if ($locked) {
            $data = array_merge($data, [
                'type' => $field->type->value,
                'translatable' => $field->translatable,
                'multiple' => $field->multiple,
                'option_list_id' => $field->option_list_id,
            ]);
        }

        $type = FieldType::tryFrom((string) ($data['type'] ?? ''));
        $isList = $type === FieldType::List;

        $data['handle'] = $field?->handle ?? ($data['handle'] ?? null);
        $data['multiple'] = $isList && (bool) ($data['multiple'] ?? false);
        $data['option_list_id'] = $isList ? ($data['option_list_id'] ?? null) : null;
        $data['translatable'] = (bool) ($data['translatable'] ?? true);
        $data['rules'] = $this->normaliseRules($data['rules'] ?? null);

        $validated = Validator::make($data, [
            'handle' => $field === null
                ? ['required', 'string', 'max:100', 'regex:/^[a-z][a-z0-9_]*$/', Rule::unique('fields', 'handle'), new ReservedFieldHandle]
                : ['required'],
            'type' => ['required', Rule::enum(FieldType::class)],
            'label' => ['required', 'array'],
            'label.'.Language::defaultCode() => ['required', 'string', 'max:255'],
            'label.*' => ['nullable', 'string', 'max:255'],
            'translatable' => ['boolean'],
            'multiple' => ['boolean'],
            'option_list_id' => [$isList ? 'required' : 'nullable', 'integer', 'exists:option_lists,id'],
            'rules' => ['nullable', 'array', $type === null ? 'prohibited' : new FieldRulesDefinition($type)],
            'rules.data_type' => ['nullable', 'string'],
            'rules.min' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'rules.max' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'rules.exact' => ['nullable', 'integer', 'min:1', 'max:65535'],
        ])->validate();

        return DB::transaction(function () use ($field, $validated, $locked): Field {
            $field ??= new Field(['handle' => $validated['handle']]);

            $attributes = [
                'type' => $validated['type'],
                'translatable' => $validated['translatable'],
                'multiple' => $validated['multiple'],
                'option_list_id' => $validated['option_list_id'] ?? null,
            ];

            if (! $locked) {
                $field->fill($attributes);
            }

            $field->rules = $validated['rules'] ?? null;
            $field->setTranslations('label', array_filter(
                array_map(fn (?string $label): string => trim((string) $label), $validated['label']),
                fn (string $label): bool => $label !== '',
            ));
            $field->save();

            return $field->refresh();
        });
    }

    /**
     * Keeps only non-empty keys (integers cast); null when nothing is left.
     *
     * @return array<string, int|string>|null
     */
    private function normaliseRules(mixed $rules): ?array
    {
        if (! is_array($rules)) {
            return null;
        }

        $clean = [];

        foreach (['data_type', 'min', 'max', 'exact'] as $key) {
            $value = $rules[$key] ?? null;

            if ($value === null || $value === '') {
                continue;
            }

            $clean[$key] = $key === 'data_type' ? (string) $value : (is_numeric($value) ? (int) $value : $value);
        }

        $unknown = array_diff_key($rules, array_flip(['data_type', 'min', 'max', 'exact']));

        return ($clean + $unknown) === [] ? null : $clean + $unknown;
    }
}
