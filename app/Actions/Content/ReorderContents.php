<?php

declare(strict_types=1);

namespace App\Actions\Content;

use App\Models\Content;
use App\Services\NavTree;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ReorderContents
{
    public function __construct(private readonly NavTree $nav) {}

    /**
     * Renumber every sibling under `$parentId` as 1..n: the listed ids first in the given order (ids of other
     * parents are ignored), the remaining siblings after them by position then id.
     *
     * @param  array<int, int|string>  $orderedIds
     *
     * @throws AuthorizationException
     */
    public function handle(?int $parentId, array $orderedIds): void
    {
        Gate::authorize('reorder', Content::class);

        DB::transaction(function () use ($parentId, $orderedIds): void {
            $siblings = Content::withTrashed()->where('parent_id', $parentId)
                ->orderBy('position')->orderBy('id')->pluck('id')->all();

            $listed = array_values(array_unique(array_intersect(array_map('intval', $orderedIds), $siblings)));
            $ordered = [...$listed, ...array_values(array_diff($siblings, $listed))];

            foreach ($ordered as $index => $id) {
                Content::withTrashed()->whereKey($id)->update(['position' => $index + 1]);
            }
        });

        $this->nav->flush();
    }
}
