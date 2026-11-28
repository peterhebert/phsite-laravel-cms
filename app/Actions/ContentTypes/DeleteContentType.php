<?php

declare(strict_types=1);

namespace App\Actions\ContentTypes;

use App\Exceptions\ContentTypeRuleException;
use App\Models\ContentType;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DeleteContentType
{
    /**
     * Delete a type that has no contents (trashed ones count: they still reserve the type).
     *
     * @throws AuthorizationException
     * @throws ContentTypeRuleException
     */
    public function handle(ContentType $type): void
    {
        Gate::authorize('manage-structure');

        DB::transaction(function () use ($type): void {
            if ($type->contents()->withTrashed()->exists()) {
                throw new ContentTypeRuleException(__('cms.exceptions.content_type_in_use'));
            }

            $type->delete();
        });
    }
}
