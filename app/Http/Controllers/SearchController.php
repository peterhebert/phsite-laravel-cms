<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\ContentTranslation\BuildSearchText;
use App\Models\ContentTranslation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class SearchController extends Controller
{
    /** @var array<string, string> */
    protected array $supportedTermCounts = [1, 2, 3, 4, 5];

    public function index(Request $request)
    {
        $query = $request->query('q');

        if ($query === null) {
            return $this->renderEmptySearch();
        }

        // Validate search query
        $this->validateQuery($query);

        // Search with published filter
        $results = ContentTranslation::search($query)
            ->published()
            ->withLiveContent()
            ->localeFilter(app()->getLocale())
            ->get();

        // Paginate
        $perPage = config('cms.content.posts_per_page', 10);
        $paginated = $results->forPagination($perPage);

        return view('theme::content.search_results', [
            'results' => $paginated->items(),
            'query' => $query,
            'perPage' => $perPage,
        ]);
    }

    private function validateQuery(string $query): void
    {
        $query = trim($query);

        // Too short
        if (strlen($query) < config('cms.search.min_query_length', 2)) {
            throw ValidationException::withMessages([
                'q' => __('cms.search.too_short', ['min' => config('cms.search.min_query_length', 2)]),
            ]);
        }

        // Too long
        if (strlen($query) > config('cms.search.max_query_length', 100)) {
            throw ValidationException::withMessages([
                'q' => __('cms.search.too_long', ['max' => config('cms.search.max_query_length', 100)]),
            ]);
        }

        // Array queries treated as invalid
        if (str_starts_with($query, '[') || str_contains($query, '[]=')) {
            throw ValidationException::withMessages([
                'q' => __('cms.search.array_query_invalid'),
            ]);
        }
    }

    private function renderEmptySearch(): \Illuminate\Http\Response
    {
        return response()->view('theme::content.search_results', [
            'results' => [],
            'query' => null,
            'perPage' => config('cms.content.posts_per_page', 10),
        ])->withStatus(200);
    }
}
