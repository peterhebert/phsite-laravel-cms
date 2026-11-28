<?php

declare(strict_types=1);

namespace App\Actions\Content;

use App\Models\Content;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class RestoreContent
{
    /**
     * @throws AuthorizationException
     * @throws ValidationException when the parent is still trashed
     */
    public function handle(Content $content): void
    {
        Gate::authorize('restore', $content);

        if ($content->parent_id !== null && Content::onlyTrashed()->whereKey($content->parent_id)->exists()) {
            throw ValidationException::withMessages(['parent_id' => __('cms.content.restore_parent_trashed')]);
        }

        $content->restore();
    }
}
