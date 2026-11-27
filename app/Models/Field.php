<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FieldType;
use Database\Factories\FieldFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\Rule;
use Spatie\Translatable\Attributes\Translatable;
use Spatie\Translatable\HasTranslations;

/**
 * `translatable` is also a column here (is the VALUE translatable?), so the translated
 * attributes are declared with the attribute instead of the HasTranslations property.
 */
#[Fillable(['handle', 'type', 'label', 'rules', 'translatable', 'multiple', 'option_list_id'])]
#[Translatable(['label'])]
class Field extends Model
{
    /** @use HasFactory<FieldFactory> */
    use HasFactory, HasTranslations;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => FieldType::class,
            'rules' => 'array',
            'translatable' => 'boolean',
            'multiple' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<OptionList, $this>
     */
    public function optionList(): BelongsTo
    {
        return $this->belongsTo(OptionList::class);
    }

    /**
     * @return HasMany<FieldAssignment, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(FieldAssignment::class);
    }

    /**
     * Map the JSON rule definition to Laravel validation rules (spec 03 §3.8).
     * Rules are always rebuilt from the definition, never from request input.
     *
     * @return array<string, array<int, mixed>>
     */
    public function validationRules(bool $required, ?string $attribute = null): array
    {
        $attribute ??= $this->handle;
        $rules = $this->rules ?? [];
        $max = isset($rules['max']) ? (int) $rules['max'] : null;
        $min = isset($rules['min']) ? (int) $rules['min'] : null;
        $exact = isset($rules['exact']) ? (int) $rules['exact'] : null;

        $own = [$required ? 'required' : 'nullable'];
        $items = [];

        switch ($this->type) {
            case FieldType::Text:
                $own[] = 'string';
                $own[] = 'max:'.($max ?? 255);
                array_push($own, ...$this->lengthRules($min, $exact));
                array_push($own, ...$this->dataTypeRules((string) ($rules['data_type'] ?? '')));
                break;
            case FieldType::Textarea:
                $own[] = 'string';
                $own[] = 'max:'.($max ?? 65535);
                array_push($own, ...$this->lengthRules($min, $exact));
                break;
            case FieldType::Richtext:
                $own[] = 'string';
                $own[] = 'max:'.($max ?? 200000);
                break;
            case FieldType::List:
                $values = $this->optionList?->items()->pluck('value')->all() ?? [];
                if ($this->multiple) {
                    $own[] = 'array';
                    if ($required) {
                        $own[] = 'min:1';
                    }
                    $items = ['string', Rule::in($values)];
                } else {
                    $own[] = 'string';
                    $own[] = Rule::in($values);
                }
                break;
            case FieldType::Media:
                $own[] = 'integer';
                $own[] = Rule::exists('media', 'id')->whereNull('deleted_at');
                break;
            case FieldType::Directory:
                $own[] = 'string';
                $own[] = 'max:700';
                break;
        }

        $result = [$attribute => $own];

        if ($items !== []) {
            $result["{$attribute}.*"] = $items;
        }

        return $result;
    }

    /**
     * @return list<string>
     */
    private function lengthRules(?int $min, ?int $exact): array
    {
        $out = [];
        if ($min !== null) {
            $out[] = "min:{$min}";
        }
        if ($exact !== null) {
            $out[] = "size:{$exact}";
        }

        return $out;
    }

    /**
     * @return list<mixed>
     */
    private function dataTypeRules(string $dataType): array
    {
        return match ($dataType) {
            'alpha' => ['alpha'],
            'alpha_numeric' => ['alpha_num'],
            'alpha_dash' => ['alpha_dash'],
            'alpha_num_spaces' => ['regex:/^[\pL\pN\s_-]+$/u'],
            'numeric' => ['numeric'],
            'integer' => ['integer'],
            'natural' => ['integer', 'min:0'],
            'natural_no_zero' => ['integer', 'min:1'],
            'email' => ['email:rfc'],
            'ip' => ['ip'],
            'date' => ['date'],
            'timezone' => ['timezone'],
            'language' => [Rule::exists('languages', 'code')->where('is_active', true)],
            default => [],
        };
    }
}
