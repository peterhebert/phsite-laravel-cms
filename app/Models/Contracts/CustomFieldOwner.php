<?php

declare(strict_types=1);

namespace App\Models\Contracts;

use App\Models\FieldAssignment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * A record that can carry custom field values (Content, Media, User, SiteSettings).
 * Implemented through the HasCustomFields trait (spec 03 section 3.6).
 */
interface CustomFieldOwner
{
    public function customFieldOwnerType(): string;

    public function customFieldOwnerId(): ?int;

    /**
     * @return HasMany<Model, $this>|null
     */
    public function customFieldTranslations(): ?HasMany;

    public function customFieldLocalesInline(): bool;

    public function customFieldIsLocalised(): bool;

    /**
     * @return Collection<string, FieldAssignment>
     */
    public function assignedFields(): Collection;

    /**
     * @return Collection<string, Model>
     */
    public function customFieldTranslationRows(): Collection;

    public function flushCustomFieldCache(): void;

    public function customValue(string $handle, ?string $locale = null): mixed;

    /**
     * @return array<string, mixed>
     */
    public function customFields(?string $locale = null): array;
}
