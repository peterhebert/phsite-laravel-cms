<?php

declare(strict_types=1);

namespace App\Actions\Content;

use App\Enums\PublishStatus;
use App\Exceptions\MissingParentTranslationException;
use App\Exceptions\ReservedSlugException;
use App\Models\Content;
use App\Models\ContentTranslation;
use App\Models\Language;
use App\Support\ContentRedirects;
use App\Support\ContentSlug;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SaveContentTranslation
{
    public function __construct(
        private readonly SaveContentBlocks $blocks,
        private readonly ContentRedirects $redirects,
        private readonly ContentSlug $slugs,
    ) {}

    /**
     * Create or update one locale of a content (spec 04 section 4.3). The slug is generated once, on create;
     * afterwards only an explicit slug changes the URL. Descendant paths are rewritten by RebuildContentPaths.
     *
     * @param  array<string, mixed>  $data  title, subtitle, slug, meta_description, status, published_at, expires_at, content_blocks
     *
     * @throws ValidationException
     * @throws MissingParentTranslationException
     * @throws ReservedSlugException
     */
    public function handle(Content $content, string $locale, array $data): ContentTranslation
    {
        if (! in_array($locale, Language::activeCodes(), true)) {
            throw ValidationException::withMessages(["translations.{$locale}" => __('cms.validation.inactive_locale', ['locale' => $locale])]);
        }

        $existing = $content->translations()->where('locale', $locale)->first();
        $parentPath = $this->parentPath($content, $locale);
        $attributes = $this->validated($locale, $existing, $data);

        [$slug, $generated] = $this->slugs->resolve($existing, $attributes['slug'] ?? null, $attributes['title'] ?? null, $locale);
        $this->slugs->assertAllowed($slug, $content->parent_id === null, $locale);
        [$slug, $path] = $this->slugs->available($existing, $locale, $slug, $parentPath, $generated);

        return DB::transaction(function () use ($content, $locale, $existing, $attributes, $slug, $path, $data): ContentTranslation {
            $values = $this->values($existing, $attributes) + ['slug' => $slug, 'path' => $path];
            $oldPath = $existing?->path;

            $translation = $existing?->fill($values) ?? new ContentTranslation(['content_id' => $content->id, 'locale' => $locale] + $values);
            $translation->save();

            if ($oldPath !== null && $oldPath !== $path) {
                $this->redirects->record($locale, $oldPath, $content->id);
            }

            $this->redirects->forgetLive($locale, $path);

            if (array_key_exists('content_blocks', $data)) {
                $translation->setRelation('content', $content->loadMissing('type'));
                $this->blocks->handle($translation, is_array($data['content_blocks']) ? $data['content_blocks'] : null);
            }

            return $translation;
        });
    }

    private function parentPath(Content $content, string $locale): ?string
    {
        if ($content->parent_id === null) {
            return null;
        }

        return ContentTranslation::query()->where('content_id', $content->parent_id)->where('locale', $locale)->value('path')
            ?? throw new MissingParentTranslationException($locale);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validated(string $locale, ?ContentTranslation $existing, array $data): array
    {
        $rules = [
            'title' => [...($existing === null ? ['required'] : ['sometimes', 'required']), 'string', 'max:255'],
            'subtitle' => ['nullable', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:320'],
            'status' => ['nullable', Rule::enum(PublishStatus::class)],
            'published_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', ...(filled($data['published_at'] ?? null) ? ['after:published_at'] : [])],
        ];

        try {
            return Validator::make(array_intersect_key($data, $rules), $rules)->validate();
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn (array $messages, string $key): array => ["translations.{$locale}.{$key}" => $messages])->all(),
            );
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function values(?ContentTranslation $existing, array $attributes): array
    {
        $values = [];

        foreach (['title', 'subtitle', 'meta_description'] as $key) {
            if ($existing === null || array_key_exists($key, $attributes)) {
                $values[$key] = $attributes[$key] ?? null;
            }
        }

        if ($existing === null || array_key_exists('status', $attributes)) {
            $values['status'] = $attributes['status'] ?? PublishStatus::Draft->value;
        }

        foreach (['published_at', 'expires_at'] as $key) {
            if ($existing === null || array_key_exists($key, $attributes)) {
                $values[$key] = filled($attributes[$key] ?? null) ? Carbon::parse($attributes[$key]) : null;
            }
        }

        return $values;
    }
}
