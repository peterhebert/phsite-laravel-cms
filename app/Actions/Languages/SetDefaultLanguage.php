<?php

declare(strict_types=1);

namespace App\Actions\Languages;

use App\Exceptions\InactiveLanguageException;
use App\Models\Language;
use App\Models\SiteSettings;
use Illuminate\Support\Facades\DB;

class SetDefaultLanguage
{
    /**
     * @throws InactiveLanguageException
     */
    public function handle(Language $language): Language
    {
        if (! $language->is_active) {
            throw new InactiveLanguageException;
        }

        DB::transaction(function () use ($language): void {
            Language::query()->where('is_default', true)->where('id', '!=', $language->id)->update(['is_default' => false]);
            $language->forceFill(['is_default' => true])->save();

            $settings = SiteSettings::get();
            $settings->default_locale = $language->code;
            $settings->save();
        });

        Language::flushCache();

        return $language;
    }
}
