<?php

declare(strict_types=1);

namespace App\Actions\Languages;

use App\Exceptions\LanguageInUseException;
use App\Models\Language;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Intl\Languages;

class SaveLanguage
{
    /**
     * @param  array{code?: string, is_active?: bool, position?: int}  $data
     *
     * @throws ValidationException
     * @throws LanguageInUseException
     */
    public function handle(?Language $language, array $data): Language
    {
        return DB::transaction(function () use ($language, $data): Language {
            if ($language === null) {
                $validated = Validator::make($data, [
                    'code' => [
                        'required', 'string', 'size:2', 'regex:/^[a-z]{2}$/',
                        Rule::in(array_keys(Languages::getNames('en'))),
                        Rule::notIn((array) config('cms.reserved_slugs', [])),
                        Rule::unique('languages', 'code'),
                    ],
                    'is_active' => ['sometimes', 'boolean'],
                ])->validate();

                $isFirst = ! Language::query()->exists();

                $language = new Language;
                $language->fill([
                    'code' => $validated['code'],
                    'is_active' => $validated['is_active'] ?? true,
                    'position' => ((int) Language::query()->max('position')) + 1,
                ]);
                $language->is_default = $isFirst;
                $language->save();

                return $language;
            }

            if (array_key_exists('is_active', $data) && ! $data['is_active'] && $language->is_active && ($language->is_default || $language->isInUse())) {
                throw new LanguageInUseException;
            }

            $language->fill(array_intersect_key($data, array_flip(['is_active', 'position'])))->save();

            return $language;
        });
    }
}
