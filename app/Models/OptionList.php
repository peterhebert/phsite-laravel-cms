<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\OptionListFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Translatable\HasTranslations;

#[Fillable(['handle', 'label'])]
class OptionList extends Model
{
    /** @use HasFactory<OptionListFactory> */
    use HasFactory, HasTranslations;

    /** @var list<string> */
    public array $translatable = ['label'];

    /** @var array<int, string>|null */
    private ?array $memoisedValues = null;

    /**
     * @return HasMany<OptionListItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OptionListItem::class)->orderBy('position')->orderBy('id');
    }

    /**
     * @return HasMany<Field, $this>
     */
    public function fields(): HasMany
    {
        return $this->hasMany(Field::class);
    }

    /**
     * Allowed item values, memoised per request.
     *
     * @return array<int, string>
     */
    public function values(): array
    {
        return $this->memoisedValues ??= $this->items()->pluck('value')->all();
    }
}
