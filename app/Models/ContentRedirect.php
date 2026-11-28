<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['locale', 'from_path', 'content_id'])]
class ContentRedirect extends Model
{
    /**
     * @return BelongsTo<Content, $this>
     */
    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }

    /**
     * The published translation this redirect points at, or null when the target is draft, expired or trashed.
     */
    public function target(): ?ContentTranslation
    {
        return ContentTranslation::query()
            ->published()
            ->withLiveContent()
            ->where('content_id', $this->content_id)
            ->where('locale', $this->locale)
            ->first();
    }
}
