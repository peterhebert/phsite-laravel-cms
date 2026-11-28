<?php

declare(strict_types=1);

namespace App\Enums;

use App\Filament\Support\ContentBlockSchemas;
use App\Models\ContentType;
use App\Models\SiteSettings;
use App\Rules\SafeLink;
use Filament\Forms\Components\Builder\Block;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

/**
 * Code-defined component block types (spec 03 section 4.2). Each type owns its
 * Filament block, its validation rules and the Blade view that renders it.
 */
enum BlockType: string
{
    case Hero = 'hero';
    case RichText = 'rich_text';
    case MediaEmbed = 'media_embed';
    case CallToAction = 'call_to_action';
    case ContentListing = 'content_listing';

    public function label(): string
    {
        return __('cms.blocks.types.'.$this->value);
    }

    public function view(): string
    {
        return 'components.blocks.'.$this->value;
    }

    public function icon(): Heroicon
    {
        return match ($this) {
            self::Hero => Heroicon::OutlinedPhoto,
            self::RichText => Heroicon::OutlinedDocumentText,
            self::MediaEmbed => Heroicon::OutlinedPlayCircle,
            self::CallToAction => Heroicon::OutlinedCursorArrowRays,
            self::ContentListing => Heroicon::OutlinedQueueList,
        };
    }

    /**
     * The Filament block; the inputs live in ContentBlockSchemas so the enum stays declarative.
     */
    public function filamentBlock(): Block
    {
        return Block::make($this->value)
            ->label($this->label())
            ->icon($this->icon())
            ->schema(ContentBlockSchemas::for($this));
    }

    /**
     * Validation rules per `data` key, in schema order. Also the whitelist of keys that survive saving.
     * Server-side authority: used by SaveContentBlocks.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $sizes = self::imageSizeRule();

        return match ($this) {
            self::Hero => [
                'heading' => ['required', 'string', 'max:150'],
                'subheading' => ['nullable', 'string', 'max:255'],
                'image_id' => ['nullable', 'integer', Rule::exists('media', 'id')->whereNull('deleted_at')],
                'image_size' => ['nullable', 'string', $sizes],
                'button_label' => ['nullable', 'string', 'max:60', 'required_with:button_url'],
                'button_url' => ['nullable', 'string', 'max:2048', new SafeLink, 'required_with:button_label'],
                'alignment' => ['required', Rule::in(['left', 'center'])],
            ],
            self::RichText => [
                'body' => ['required', 'string', 'max:200000'],
            ],
            self::MediaEmbed => [
                'source' => ['required', Rule::in(['media', 'url'])],
                'media_id' => ['nullable', 'integer', 'required_if:source,media', Rule::exists('media', 'id')->whereNull('deleted_at')],
                'size' => ['nullable', 'string', $sizes],
                'url' => ['nullable', 'string', 'required_if:source,url', 'url:https', 'max:2048'],
                'caption' => ['nullable', 'string', 'max:255'],
            ],
            self::CallToAction => [
                'heading' => ['required', 'string', 'max:150'],
                'text' => ['nullable', 'string', 'max:500'],
                'button_label' => ['required', 'string', 'max:60'],
                'button_url' => ['required', 'string', 'max:2048', new SafeLink],
                'style' => ['required', Rule::in(['primary', 'secondary'])],
            ],
            self::ContentListing => [
                'content_type_id' => ['required', 'integer', Rule::exists((new ContentType)->getTable(), 'id')],
                'tag_id' => ['nullable', 'integer', 'exists:tags,id'],
                'limit' => ['required', 'integer', 'min:1', 'max:'.(int) config('cms.blocks.listing_max_items')],
                'order' => ['required', Rule::in(['newest', 'position', 'title'])],
                'show_excerpt' => ['boolean'],
            ],
        };
    }

    /**
     * The current preset handles plus `original` (spec 05 section 1.4); a stale handle fails validation.
     */
    private static function imageSizeRule(): In
    {
        return Rule::in([...array_keys(SiteSettings::get()->imagePresets()), 'original']);
    }
}
