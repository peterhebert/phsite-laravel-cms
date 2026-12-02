<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ContentTranslation;

class SearchContent
{
    public function search(string $query): \Illuminate\Database\Eloquent\Builder
    {
        $terms = $this->parseTerms($query);

        return ContentTranslation::query()
            ->where(function ($q) use ($terms) {
                foreach ($terms as $term) {
                    $q->where(function ($sub) use ($term) {
                        $sub->where('title', 'LIKE', "%{$term}%")
                            ->orWhere('subtitle', 'LIKE', "%{$term}%")
                            ->orWhere('meta_description', 'LIKE', "%{$term}%")
                            ->orWhere('search_text', 'LIKE', "%{$term}%");
                    });
                }
            });
    }

    private function parseTerms(string $query): array
    {
        // Split on whitespace, filter empty, limit to max terms
        $maxTerms = config('cms.search.max_terms', 5);
        $terms = array_filter(explode(' ', $query));

        return array_slice($terms, 0, $maxTerms);
    }
}