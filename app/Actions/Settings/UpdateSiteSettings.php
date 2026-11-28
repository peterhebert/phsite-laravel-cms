<?php

declare(strict_types=1);

namespace App\Actions\Settings;

use App\Actions\Languages\SetDefaultLanguage;
use App\Actions\Fields\SaveCustomFieldValues;
use App\Events\ImagePresetsChanged;
use App\Models\Language;
use App\Models\SiteSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UpdateSiteSettings
{
    public const REQUIRED_PRESETS = ['thumb', 'small', 'medium', 'large'];

    public function __construct(
        private readonly SetDefaultLanguage $setDefaultLanguage,
        private readonly SaveCustomFieldValues $customFields,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function handle(array $data): SiteSettings
    {
        $validated = $this->validate($data);
        $presets = $this->normalisePresets($validated['image_sizes']);

        $settings = SiteSettings::get();
        $presetsChanged = $settings->image_sizes !== $presets;

        DB::transaction(function () use ($settings, $validated, $presets, $data): void {
            $settings->fill([
                'theme' => $validated['theme'],
                'timezone' => $validated['timezone'],
                'home_content_id' => $validated['home_content_id'] ?? null,
                'default_content_type_id' => $validated['default_content_type_id'] ?? null,
                'posts_per_page' => $validated['posts_per_page'],
                'thumbs_per_page' => $validated['thumbs_per_page'],
                'webmaster_id' => $validated['webmaster_id'] ?? null,
                'editor_id' => $validated['editor_id'] ?? null,
                'image_sizes' => $presets,
            ]);

            foreach (['title', 'subtitle', 'keywords'] as $attribute) {
                $settings->setTranslations($attribute, array_filter(
                    (array) ($validated[$attribute] ?? []),
                    fn (mixed $value): bool => $value !== null && $value !== '',
                ));
            }

            $settings->save();

            if (isset($data['fields']) || isset($data['translatable_fields'])) {
                $this->customFields->handle(
                    $settings,
                    (array) ($data['fields'] ?? []),
                    (array) ($data['translatable_fields'] ?? []),
                );
            }

            if ($validated['default_locale'] !== Language::defaultCode()) {
                $this->setDefaultLanguage->handle(Language::query()->where('code', $validated['default_locale'])->firstOrFail());
            }
        });

        if ($presetsChanged) {
            ImagePresetsChanged::dispatch();
        }

        return SiteSettings::get();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validate(array $data): array
    {
        $defaultLocale = Language::defaultCode();
        $themes = collect(File::directories(resource_path('views/themes')))->map(fn (string $dir): string => basename($dir))->all();
        $sizes = is_array($data['image_sizes'] ?? null) ? $data['image_sizes'] : [];

        $validator = Validator::make($data, [
            'title' => ['required', 'array'],
            'title.'.$defaultLocale => ['required', 'string', 'max:255'],
            'title.*' => ['nullable', 'string', 'max:255'],
            'subtitle' => ['nullable', 'array'],
            'subtitle.*' => ['nullable', 'string', 'max:255'],
            'keywords' => ['nullable', 'array'],
            'keywords.*' => ['nullable', 'string', 'max:500'],
            'theme' => ['required', 'string', Rule::in($themes)],
            'timezone' => ['required', 'timezone'],
            'default_locale' => ['required', Rule::exists('languages', 'code')->where('is_active', true)],
            'home_content_id' => ['nullable', 'integer', Rule::exists('contents', 'id')->whereNull('deleted_at')],
            'default_content_type_id' => ['nullable', 'integer', 'exists:content_types,id'],
            'posts_per_page' => ['required', 'integer', 'min:1', 'max:100'],
            'thumbs_per_page' => ['required', 'integer', 'min:1', 'max:200'],
            'webmaster_id' => ['nullable', 'integer', 'exists:users,id'],
            'editor_id' => ['nullable', 'integer', 'exists:users,id'],
            'image_sizes' => ['required', 'array', 'min:4', 'max:20'],
            'image_sizes.*.handle' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{0,29}$/', 'distinct'],
            'image_sizes.*.mode' => ['required', 'in:scale,crop'],
            'image_sizes.*.width' => ['required', 'integer', 'min:16', 'max:4096'],
        ]);

        $validator->sometimes(
            array_map(fn (int|string $i): string => "image_sizes.$i.height", array_keys(array_filter($sizes, fn (mixed $row): bool => is_array($row) && ($row['mode'] ?? null) === 'crop'))),
            ['required', 'integer', 'min:16', 'max:4096'],
            fn (): bool => true,
        );

        $validator->after(function ($validator) use ($sizes): void {
            $handles = collect($sizes)->pluck('handle')->filter()->all();

            if (array_diff(self::REQUIRED_PRESETS, $handles) !== []) {
                $validator->errors()->add('image_sizes', __('cms.settings.required_presets'));
            }
        });

        return $validator->validate();
    }

    /**
     * Converts the Repeater list into the keyed preset object.
     *
     * @param  array<int, array{handle: string, mode: string, width: int|string, height?: int|string|null}>  $list
     * @return array<string, array{mode: string, width: int, height: int|null}>
     */
    private function normalisePresets(array $list): array
    {
        $presets = [];

        foreach ($list as $row) {
            $presets[$row['handle']] = [
                'mode' => $row['mode'],
                'width' => (int) $row['width'],
                'height' => $row['mode'] === 'crop' ? (int) $row['height'] : null,
            ];
        }

        return $presets;
    }
}
