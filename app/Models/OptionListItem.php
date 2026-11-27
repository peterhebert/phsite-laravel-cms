<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\OptionListItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Translatable\HasTranslations;

#[Fillable(['option_list_id', 'value', 'label', 'position'])]
class OptionListItem extends Model
{
    /** @use HasFactory<OptionListItemFactory> */
    use HasFactory, HasTranslations;

    /** @var list<string> */
    public array $translatable = ['label'];

    /**
     * @return BelongsTo<OptionList, $this>
     */
    public function list(): BelongsTo
    {
        return $this->belongsTo(OptionList::class, 'option_list_id');
    }
}
