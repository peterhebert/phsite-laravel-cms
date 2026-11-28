<?php

declare(strict_types=1);

namespace App\Actions\Fields;

use App\Exceptions\OptionListInUseException;
use App\Models\OptionList;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DeleteOptionList
{
    /**
     * @throws OptionListInUseException
     */
    public function handle(OptionList $list): void
    {
        Gate::authorize('manage-structure');

        DB::transaction(function () use ($list): void {
            if ($list->fields()->exists()) {
                throw new OptionListInUseException;
            }

            $list->delete();
        });
    }
}
