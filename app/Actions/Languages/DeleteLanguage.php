<?php

declare(strict_types=1);

namespace App\Actions\Languages;

use App\Exceptions\LanguageInUseException;
use App\Models\Language;
use Illuminate\Support\Facades\DB;

class DeleteLanguage
{
    /**
     * @throws LanguageInUseException
     */
    public function handle(Language $language): void
    {
        if ($language->is_default || $language->isInUse()) {
            throw new LanguageInUseException;
        }

        DB::transaction(function () use ($language): void {
            $language->delete();

            Language::query()->orderBy('position')->get()->each(function (Language $row, int $index): void {
                if ($row->position !== $index + 1) {
                    $row->forceFill(['position' => $index + 1])->save();
                }
            });
        });
    }
}
