<?php

declare(strict_types=1);

namespace App\Actions\Content;

use App\Enums\BlockType;
use App\Models\ContentTranslation;
use App\Support\RichtextSanitiser;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SaveContentBlocks
{
    public function __construct(private readonly RichtextSanitiser $sanitiser) {}

    /**
     * Validate, sanitise and store a translation's component blocks (spec 03 section 4.4).
     * Called by SaveContentTranslation inside the caller's transaction.
     *
     * @param  array<int|string, mixed>|null  $blocks  Filament's UUID-keyed builder state or a list
     * @return list<array{type: string, data: array<string, mixed>}>|null the stored blocks
     *
     * @throws ValidationException
     */
    public function handle(ContentTranslation $translation, ?array $blocks): ?array
    {
        if (! $translation->content->type->has_blocks) {
            return $translation->content_blocks;
        }

        if ($blocks === null || $blocks === []) {
            $translation->content_blocks = null;
            $translation->save();

            return null;
        }

        $max = (int) config('cms.blocks.max_per_page');
        $items = array_values($blocks);

        if (count($items) > $max) {
            throw ValidationException::withMessages(['content_blocks' => __('cms.blocks.too_many', ['max' => $max])]);
        }

        $clean = [];

        foreach ($items as $index => $item) {
            $clean[] = $this->cleanBlock($item, $index);
        }

        $translation->content_blocks = $clean;
        $translation->save();

        return $clean;
    }

    /**
     * @return array{type: string, data: array<string, mixed>}
     *
     * @throws ValidationException
     */
    private function cleanBlock(mixed $item, int $index): array
    {
        $key = "content_blocks.{$index}";
        $type = is_array($item) && is_string($item['type'] ?? null) ? BlockType::tryFrom($item['type']) : null;

        if ($type === null || ! is_array($item['data'] ?? null)) {
            throw ValidationException::withMessages([$key => __('cms.blocks.unknown_type')]);
        }

        $rules = $type->rules();
        $data = array_intersect_key($this->trimStrings($item['data']), $rules);

        try {
            $validated = Validator::make($data, $rules)->validate();
        } catch (ValidationException $e) {
            // Re-key every error under the block so the editor can show it next to the right item.
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn (array $messages, string $field): array => ["{$key}.data.{$field}" => $messages])->all(),
            );
        }

        return ['type' => $type->value, 'data' => $this->finalise($type, $validated)];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function trimStrings(array $data): array
    {
        return array_map(fn (mixed $value): mixed => is_string($value) && ! $this->isHtml($value) ? $this->emptyToNull(trim($value)) : $value, $data);
    }

    private function emptyToNull(string $value): ?string
    {
        return $value === '' ? null : $value;
    }

    private function isHtml(string $value): bool
    {
        return $value !== strip_tags($value);
    }

    /**
     * Purify rich text, cast ids to int, drop empty optional keys and keys not used by the chosen source.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function finalise(BlockType $type, array $data): array
    {
        if ($type === BlockType::RichText) {
            $data['body'] = $this->sanitiser->clean((string) $data['body']);
        }

        if ($type === BlockType::MediaEmbed) {
            unset($data[$data['source'] === 'media' ? 'url' : 'media_id'], $data[$data['source'] === 'media' ? 'url' : 'size']);
        }

        foreach (['image_id', 'media_id', 'content_type_id', 'tag_id', 'limit'] as $key) {
            if (isset($data[$key])) {
                $data[$key] = (int) $data[$key];
            }
        }

        if (isset($data['show_excerpt'])) {
            $data['show_excerpt'] = (bool) $data['show_excerpt'];
        }

        return array_filter($data, fn (mixed $value): bool => $value !== null);
    }
}
