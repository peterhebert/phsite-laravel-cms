<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ContentTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Spatie\Translatable\HasTranslations;

#[Fillable(['handle', 'label', 'template', 'is_index', 'parent_type_id', 'show_on_home', 'in_feed', 'children_in_menu', 'has_blocks'])]
class ContentType extends Model
{
    /** @use HasFactory<ContentTypeFactory> */
    use HasFactory, HasTranslations;

    /** @var list<string> */
    public array $translatable = ['label'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_index' => 'boolean',
            'show_on_home' => 'boolean',
            'in_feed' => 'boolean',
            'children_in_menu' => 'boolean',
            'has_blocks' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Content, $this>
     */
    public function contents(): HasMany
    {
        return $this->hasMany(Content::class);
    }

    /**
     * @return BelongsTo<ContentType, $this>
     */
    public function parentType(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_type_id');
    }

    /**
     * @return HasMany<ContentType, $this>
     */
    public function childTypes(): HasMany
    {
        return $this->hasMany(self::class, 'parent_type_id');
    }

    /**
     * Contents that may be the parent of a content of this type (spec 04 section 4.2): the required parent type,
     * or, for types without one, any content whose type is not an index type.
     *
     * @return Builder<Content>
     */
    public function allowedParentQuery(): Builder
    {
        $query = Content::query()->orderBy('id');

        if ($this->parent_type_id !== null) {
            return $query->where('content_type_id', $this->parent_type_id);
        }

        return $query->whereHas('type', fn (Builder $type) => $type->where('is_index', false));
    }

    /**
     * @return MorphMany<FieldAssignment, $this>
     */
    public function fieldAssignments(): MorphMany
    {
        return $this->morphMany(FieldAssignment::class, 'owner')->orderBy('position');
    }
}
