<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FieldType;
use App\Rules\CharacterLength;
use App\Rules\EmailList;
use App\Rules\MediaDirectory;
use App\Rules\MediaPath;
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
     * Label in the requested locale, then the default locale, then any label, then the handle.
     */
    public function localizedLabel(?string $locale = null): string
    {
        $labels = array_filter($this->getTranslations('label'), fn (mixed $label): bool => filled($label));

        foreach ([$locale ?? app()->getLocale(), Language::defaultCode()] as $code) {
            if (isset($labels[$code])) {
                return (string) $labels[$code];
            }
        }

        return (string) (reset($labels) ?: $this->handle);
    }

    public function isLocked(): bool
    {
        return $this->assignments()->exists();
    }

    /**
     * @return list<string>
     */
    public static function reservedHandles(): array
    {
        return array_values((array) config('cms.reserved_field_handles', []));
    }

    /**
     * Map the JSON rule definition to Laravel validation rules (spec 03 section 3.8).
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
        $hasLength = $min !== null || $max !== null || $exact !== null;

        $own = [$required ? 'required' : 'nullable'];
        $items = [];

        switch ($this->type) {
            case FieldType::Text:
                $own[] = 'string';
                $own[] = 'max:'.($max ?? 255);
                if ($hasLength) {
                    $own[] = new CharacterLength($min, $max, $exact);
                }
                array_push($own, ...$this->dataTypeRules((string) ($rules['data_type'] ?? '')));
                break;
            case FieldType::Textarea:
                $own[] = 'string';
                $own[] = 'max:'.($max ?? 65535);
                if ($hasLength) {
                    $own[] = new CharacterLength($min, $max, $exact);
                }
                break;
            case FieldType::Richtext:
                $own[] = 'string';
                $own[] = 'max:200000';
                if ($hasLength) {
                    $own[] = new CharacterLength($min, $max, $exact, stripTags: true);
                }
                break;
            case FieldType::List:
                $values = $this->optionList?->values() ?? [];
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
                $own[] = new MediaDirectory;
                break;
        }

        $result = [$attribute => $own];

        if ($items !== []) {
            $result["{$attribute}.*"] = $items;
        }

        return $result;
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
            'emails' => [new EmailList],
            'ip' => ['ip'],
            'date' => ['date'],
            'timezone' => ['timezone'],
            'language' => [Rule::exists('languages', 'code')->where('is_active', true)],
            'url' => ['url:http,https'],
            'path_dir' => [new MediaPath(true)],
            'path_file' => [new MediaPath(false)],
            default => [],
        };
    }
}
