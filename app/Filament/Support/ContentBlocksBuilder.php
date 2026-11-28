<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Enums\BlockType;
use Filament\Forms\Components\Builder;

/**
 * The component page builder bound to `translations.{locale}.content_blocks` (spec 03 section 4.2).
 * ContentResource (Phase 4) shows it only when the content type has `has_blocks`.
 */
class ContentBlocksBuilder
{
    public static function make(string $statePath): Builder
    {
        return Builder::make($statePath)
            ->label(__('cms.blocks.label'))
            ->blocks(array_map(fn (BlockType $type) => $type->filamentBlock(), BlockType::cases()))
            ->collapsible()
            ->cloneable()
            ->reorderableWithButtons()
            ->maxItems((int) config('cms.blocks.max_per_page'))
            ->addActionLabel(__('cms.blocks.add'));
    }
}
