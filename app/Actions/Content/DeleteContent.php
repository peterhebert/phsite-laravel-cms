<?php

declare(strict_types=1);

namespace App\Actions\Content;

use App\Exceptions\ContentHasChildrenException;
use App\Models\Content;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DeleteContent
{
    /**
     * Soft delete (keeps the path reservation). Blocked while non-trashed children exist.
     *
     * @throws AuthorizationException
     * @throws ContentHasChildrenException
     */
    public function handle(Content $content): void
    {
        Gate::authorize('delete', $content);

        DB::transaction(function () use ($content): void {
            if ($content->children()->exists()) {
                throw new ContentHasChildrenException;
            }

            $content->delete();
        });
    }

    /**
     * Permanent delete: needs `manage-structure` and no child rows at all, trashed ones included.
     *
     * @throws AuthorizationException
     * @throws ContentHasChildrenException
     */
    public function forceDelete(Content $content): void
    {
        Gate::authorize('forceDelete', $content);

        DB::transaction(function () use ($content): void {
            if ($content->children()->withTrashed()->exists()) {
                throw new ContentHasChildrenException;
            }

            $content->forceDelete();
        });
    }
}
