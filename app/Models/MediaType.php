<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\MediaTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Spatie\Translatable\HasTranslations;

#[Fillable(['handle', 'label', 'mime_prefix'])]
class MediaType extends Model
{
    /** @use HasFactory<MediaTypeFactory> */
    use HasFactory, HasTranslations;

    /** @var list<string> */
    public array $translatable = ['label'];

    /**
     * @return HasMany<Media, $this>
     */
    public function media(): HasMany
    {
        return $this->hasMany(Media::class);
    }

    /**
     * @return MorphMany<FieldAssignment, $this>
     */
    public function fieldAssignments(): MorphMany
    {
        return $this->morphMany(FieldAssignment::class, 'owner')->orderBy('position');
    }
}
