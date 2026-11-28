<?php

declare(strict_types=1);

namespace App\Actions\Tags;

use App\Models\Tag;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DeleteTag
{
    /**
     * Detach the tag from every content, then delete it. Returns the number of contents that were tagged.
     *
     * @throws AuthorizationException
     */
    public function handle(Tag $tag): int
    {
        Gate::authorize('delete', $tag);

        return DB::transaction(function () use ($tag): int {
            $affected = $tag->contents()->count();
            $tag->contents()->detach();
            $tag->delete();

            return $affected;
        });
    }
}
