<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\ContentTranslation\BuildSearchText;
use App\Models\ContentTranslation;
use Illuminate\Console\Command;

class SearchReindexCommand extends Command
{
    protected $signature = 'cms:search-reindex';
    protected $description = 'Rebuild search_text column on all content translations';

    public function handle(): int
    {
        ContentTranslation::query()
            ->chunk(100, function ($translations) {
                foreach ($translations as $translation) {
                    $builder = new BuildSearchText();
                    $searchText = $builder($translation);
                    $translation->search_text = $searchText;
                    $translation->saveQuietly();
                }
            });

        $this->info('Search text rebuilt successfully.');

        return 0;
    }
}