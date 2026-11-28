<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Enums\FieldType;
use App\Models\Field;
use App\Models\FieldAssignment;
use App\Models\Language;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Read side of the custom field engine (spec 03 section 3.6): assigned fields only,
 * locale -> default-locale fallback, and one query per concern (assignments, translations).
 *
 * @mixin Model
 */
trait HasCustomFields
{
    /** @var Collection<string, FieldAssignment>|null */
    private ?Collection $assignedFieldsByHandle = null;

    /** @var Collection<string, Model>|null */
    private ?Collection $customFieldRows = null;

    /**
     * @return string 'content_type' | 'media_type' | 'user' | 'site'
     */
    abstract public function customFieldOwnerType(): string;

    abstract public function customFieldOwnerId(): ?int;

    /**
     * @return HasMany<Model, $this>|null
     */
    abstract public function customFieldTranslations(): ?HasMany;

    /**
     * Whether translatable values live inside `fields` as {handle: {locale: value}} (site settings).
     */
    public function customFieldLocalesInline(): bool
    {
        return false;
    }

    /**
     * Users have no translations: `translatable` is ignored for them.
     */
    public function customFieldIsLocalised(): bool
    {
        return $this->customFieldLocalesInline() || $this->customFieldTranslations() !== null;
    }

    /**
     * Assignments (with field, option list and items) ordered by position; memoised per instance.
     *
     * @return Collection<string, FieldAssignment> keyed by field handle
     */
    public function assignedFields(): Collection
    {
        return $this->assignedFieldsByHandle ??= $this->loadAssignedFields();
    }

    /**
     * Translation rows keyed by locale; one query, memoised per instance.
     *
     * @return Collection<string, Model>
     */
    public function customFieldTranslationRows(): Collection
    {
        return $this->customFieldRows ??= ($this->customFieldTranslations()?->get()->keyBy('locale') ?? collect());
    }

    public function flushCustomFieldCache(): void
    {
        $this->assignedFieldsByHandle = null;
        $this->customFieldRows = null;
    }

    public function customValue(string $handle, ?string $locale = null): mixed
    {
        $assignment = $this->assignedFields()->get($handle);

        return $assignment === null ? null : $this->resolveCustomValue($assignment->field, $locale ?? app()->getLocale());
    }

    /**
     * @return array<string, mixed> handle => value, assigned fields only
     */
    public function customFields(?string $locale = null): array
    {
        $locale ??= app()->getLocale();

        return $this->assignedFields()
            ->map(fn (FieldAssignment $assignment): mixed => $this->resolveCustomValue($assignment->field, $locale))
            ->reject(fn (mixed $value): bool => $value === null)
            ->all();
    }

    /**
     * @return Collection<string, FieldAssignment>
     */
    private function loadAssignedFields(): Collection
    {
        $ownerId = $this->customFieldOwnerId();

        if ($ownerId === null && $this->customFieldOwnerType() !== 'user') {
            return collect();
        }

        return FieldAssignment::query()
            ->forOwner($this->customFieldOwnerType(), $ownerId)
            ->with('field.optionList.items')
            ->get()
            ->keyBy(fn (FieldAssignment $assignment): string => $assignment->field->handle);
    }

    private function resolveCustomValue(Field $field, string $locale): mixed
    {
        if (! $field->translatable || ! $this->customFieldIsLocalised()) {
            return $this->exposedCustomValue($field, $this->storedNeutralValue($field->handle));
        }

        foreach (array_unique([$locale, Language::defaultCode()]) as $code) {
            $value = $this->exposedCustomValue($field, $this->storedTranslatedValue($field->handle, $code));

            if ($value !== null) {
                return $value;
            }
        }

        return null;
    }

    private function storedNeutralValue(string $handle): mixed
    {
        return ((array) ($this->getAttribute('fields') ?? []))[$handle] ?? null;
    }

    private function storedTranslatedValue(string $handle, string $locale): mixed
    {
        if ($this->customFieldLocalesInline()) {
            $value = ((array) ($this->getAttribute('fields') ?? []))[$handle] ?? null;

            return is_array($value) && ! array_is_list($value) ? ($value[$locale] ?? null) : null;
        }

        return ((array) ($this->customFieldTranslationRows()->get($locale)?->getAttribute('fields') ?? []))[$handle] ?? null;
    }

    /**
     * Drops list values that are no longer options and turns "empty" into null.
     * Empty means null, '', whitespace-only or []; 0, '0' and false are values.
     */
    private function exposedCustomValue(Field $field, mixed $value): mixed
    {
        if ($field->type === FieldType::List && $value !== null) {
            $known = $field->optionList?->values() ?? [];

            $value = is_array($value)
                ? array_values(array_filter($value, fn (mixed $item): bool => in_array($item, $known, true)))
                : (in_array($value, $known, true) ? $value : null);
        }

        $empty = $value === null || $value === [] || (is_string($value) && trim($value) === '');

        return $empty ? null : $value;
    }
}
