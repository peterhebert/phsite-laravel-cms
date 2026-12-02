<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\Language;
use App\Models\Media;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Arr;
use DOMDocument;
use DOMXPath;

/**
 * Resolves <cms-media> custom elements in rich text HTML.
 *
 * Spec 05 §3.6:
 * - Finds all <cms-media> via DOMDocument (HTML fragment, no network/entity loading).
 * - Batch-loads media by distinct id, constrained to published images.
 * - Replaces each element with <img> or <figure> markup.
 * - Unknown/unpublished/trashed ids → empty string + warning log.
 * - Unknown size handle → fallback to original URL.
 * - Result wrapped in HtmlString after pipeline (input was purified on save).
 */
final class RichtextMediaResolver
{
    /**
     * Resolve all <cms-media> elements in the given HTML string.
     *
     * @param  string  $html  HTML containing <cms-media> elements
     * @param  string  $locale The page locale for localized text
     *
     * @return HtmlString The resolved HTML with <cms-media> replaced by <img>/<figure> markup
     */
    public static function resolve(string $html, string $locale): HtmlString
    {
        $resolver = new static();
        $result = $resolver->doResolve($html, $locale);

        return new HtmlString($result);
    }

    /**
     * Core resolution logic.
     */
    protected function doResolve(string $html, string $locale): string
    {
        $doc = new DOMDocument();
        $doc->preserveWhiteSpace = false;

        // Suppress libxml errors for custom elements like <cms-media>
        libxml_use_internal_errors(true);
        $doc->loadHTML($html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();

        $xpath = new DOMXPath($doc);
        // Use local-name() to find <cms-media> elements without namespace dependency.
        // This works because DOMDocument parses the tag name even for custom elements
        // when using loadHTML with the NOIMPLIED/NODEFDTD flags.
        $cmsMediaNodes = $xpath->query('//*[local-name()="cms-media"]');

        if ($cmsMediaNodes->length === 0) {
            return $html;
        }

        // Collect distinct media ids
        $ids = [];
        for ($i = 0; $i < $cmsMediaNodes->length; $i++) {
            $idNode = $cmsMediaNodes->item($i)->getAttribute('id');
            if ($idNode !== '') {
                $ids[] = (int) $idNode;
            }
        }

        // Deduplicate ids
        $uniqueIds = array_unique($ids);

        if (empty($uniqueIds)) {
            return $html;
        }

        // Batch-load published media with translations
        $mediaMap = $this->loadPublishedMedia($uniqueIds, $locale);

        // Process each <cms-media> node
        for ($i = $cmsMediaNodes->length - 1; $i >= 0; $i--) {
            $node = $cmsMediaNodes->item($i);
            $replacement = $this->buildReplacement($node, $mediaMap, $locale);

            if ($replacement !== null) {
                $fragment = $doc->createDocumentFragment();
                $fragment->appendXML($replacement);
                $node->parentNode->replaceChild($fragment, $node);
            } else {
                // Remove the node (unresolvable)
                $node->parentNode->removeChild($node);
                Log::warning('Unresolved cms-media', ['media_id' => (int) $node->getAttribute('id')]);
            }
        }

        return $doc->saveHTML();
    }

    /**
     * Load published media by IDs with translations for the locale.
     *
     * @return array<int, Media>
     */
    protected function loadPublishedMedia(array $ids, string $locale): array
    {
        $defaultLocale = Language::defaultCode();

        // Load raster images first (for sized derivatives)
        $rasterMedia = Media::query()
            ->whereIn('id', $ids)
            ->where('is_published', true)
            ->where('is_external', false)
            ->whereIn('mime_type', Arr::flatten(config()->get('media.raster_images', [])))
            ->with(['translations' => function ($q) use ($locale, $defaultLocale) {
                $q->where('locale', $locale)->orWhere('locale', $defaultLocale);
            }])
            ->get()
            ->keyBy('id')
            ->toArray();

        // Load external media
        $externalMedia = Media::query()
            ->whereIn('id', $ids)
            ->where('is_published', true)
            ->where('is_external', true)
            ->with(['translations' => function ($q) use ($locale, $defaultLocale) {
                $q->where('locale', $locale)->orWhere('locale', $defaultLocale);
            }])
            ->get()
            ->keyBy('id')
            ->toArray();

        // Load non-raster local media (pdf, audio, video, etc.)
        $localMedia = Media::query()
            ->whereIn('id', $ids)
            ->where('is_published', true)
            ->where('is_external', false)
            ->whereNotIn('mime_type', Arr::flatten(config()->get('media.raster_images', [])))
            ->with(['translations' => function ($q) use ($locale, $defaultLocale) {
                $q->where('locale', $locale)->orWhere('locale', $defaultLocale);
            }])
            ->get()
            ->keyBy('id')
            ->toArray();

        return $rasterMedia + $externalMedia + $localMedia;
    }

    /**
     * Build replacement markup for a <cms-media> node.
     */
    protected function buildReplacement(\DOMElement $node, array $mediaMap, string $locale): ?string
    {
        $idAttr = $node->getAttribute('id');
        $sizeAttr = $node->getAttribute('size');
        $alignAttr = $node->getAttribute('align');
        $captionAttr = $node->getAttribute('caption');

        // Skip if id is empty or not numeric
        if (! $idAttr || ! is_numeric($idAttr)) {
            return null;
        }

        $mediaId = (int) $idAttr;
        $media = $mediaMap[$mediaId] ?? null;

        // Unpublished/trashed/unknown media
        if (! $media || ! $media['is_published']) {
            return null;
        }

        // Convert to Media model for method access
        $mediaModel = Media::find($mediaId);
        if (! $mediaModel) {
            return null;
        }

        // Determine display size
        $size = $sizeAttr ?? 'original';
        if (! in_array($size, ['original']) && ! $mediaModel->isImage()) {
            $size = 'original';
        }

        // Resolve the URL
        $url = $mediaModel->publicUrl($size);

        // External media renders as a link per spec 05 §3.6
        if ($mediaModel->is_external) {
            $title = $mediaModel->title($locale);
            if (! $title) {
                $title = basename($mediaModel->filename());
            }

            // Validate URL scheme (http/https only)
            $scheme = parse_url($url, PHP_URL_SCHEME);
            if (! in_array($scheme, ['http', 'https'], true)) {
                return null;
            }

            return '<a href="' . e($url) . '" rel="noopener noreferrer">' . e($title) . '</a>';
        }

        // If size is unknown and not original, fall back to original
        if ($size !== 'original' && $url === $mediaModel->originalUrl()) {
            $size = 'original';
            $url = $mediaModel->originalUrl();
        }

        // Build alt text (localized)
        $altText = $mediaModel->altText($locale);

        // Build title (localized)
        $title = $mediaModel->title($locale);
        if (! $title) {
            $title = basename($mediaModel->filename());
        }

        // Determine if we need figure wrapper
        $needsFigure = ! empty($captionAttr) || ($alignAttr !== '' && $alignAttr !== 'none');

        // Build the image markup
        $imgMarkup = '<img src="' . e($url) . '" '
            . 'width="' . $mediaModel->width . '" '
            . 'height="' . $mediaModel->height . '" '
            . 'alt="' . e($altText) . '" '
            . 'loading="lazy" decoding="async" />';

        if ($needsFigure) {
            $figureClass = 'cms-media cms-media--' . $alignAttr;
            $captionHtml = '';

            if (! empty($captionAttr)) {
                $captionTitle = $title;
                $captionHtml = '<figcaption>' . e($captionTitle) . '</figcaption>';
            }

            $figureMarkup = '<figure class="' . e($figureClass) . '">'
                . $imgMarkup
                . $captionHtml
                . '</figure>';

            return $figureMarkup;
        }

        return $imgMarkup;
    }
}
