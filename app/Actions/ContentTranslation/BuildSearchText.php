<?php

declare(strict_types=1);

namespace App\Actions\ContentTranslation;

use App\Models\ContentTranslation;
use Illuminate\Support\Str;

class BuildSearchText
{
    public function __invoke(ContentTranslation $translation): string
    {
        $parts = [];

        // Title (most important)
        $parts[] = $translation->title;

        // Subtitle
        if ($translation->subtitle) {
            $parts[] = $translation->subtitle;
        }

        // Meta description
        if ($translation->meta_description) {
            $parts[] = $translation->meta_description;
        }

        // Custom fields (language-neutral and translatable)
        if ($translation->fields) {
            foreach ($translation->fields as $value) {
                if (is_string($value)) {
                    $parts[] = $value;
                } elseif (is_array($value)) {
                    foreach ($value as $v) {
                        if (is_string($v)) {
                            $parts[] = $v;
                        }
                    }
                }
            }
        }

        // Content blocks
        if ($translation->content_blocks) {
            foreach ($translation->content_blocks as $block) {
                if (isset($block['data']) && is_array($block['data'])) {
                    foreach ($block['data'] as $value) {
                        if (is_string($value)) {
                            $parts[] = $value;
                        }
                    }
                }
            }
        }

        // Join and clean: strip tags, decode entities, collapse whitespace
        $text = implode(' ', $parts);
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/u', ' ', $text);
        $text = trim($text);

        return $text;
    }
}