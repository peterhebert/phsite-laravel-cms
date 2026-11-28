<?php

declare(strict_types=1);

namespace App\View\Components;

use App\Enums\BlockType;
use App\Models\ContentTranslation;
use App\Support\ContentBlockResolver;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Log;
use Illuminate\View\Component;

/**
 * `<x-content-blocks :translation="$translation" />` (spec 03 section 4.5).
 * Renders a translation's blocks in order; unknown or malformed blocks are skipped with a warning.
 */
class ContentBlocks extends Component
{
    public function __construct(public readonly ContentTranslation $translation) {}

    /**
     * @return list<array{component: string, data: array<string, mixed>}>
     */
    protected function resolvedBlocks(): array
    {
        if (! $this->translation->content->type->has_blocks) {
            return [];
        }

        $resolver = app(ContentBlockResolver::class);
        $rendered = [];

        foreach ((array) $this->translation->content_blocks as $block) {
            $type = is_array($block) && is_string($block['type'] ?? null) ? BlockType::tryFrom($block['type']) : null;

            if ($type === null || ! is_array($block['data'] ?? null) || ! view()->exists($type->view())) {
                Log::warning('Unknown content block', [
                    'type' => is_array($block) ? ($block['type'] ?? null) : null,
                    'translation_id' => $this->translation->id,
                ]);

                continue;
            }

            $rendered[] = [
                'component' => 'blocks.'.$type->value,
                'data' => $resolver->resolve($type, $block['data'], $this->translation->locale),
            ];
        }

        return $rendered;
    }

    public function render(): View
    {
        return view('components.content-blocks', ['blocks' => $this->resolvedBlocks()]);
    }
}
