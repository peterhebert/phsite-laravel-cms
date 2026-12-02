<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Media\ClearMediaCache;
use App\Models\Media;
use Illuminate\Console\Command;

class ClearMediaCacheCommand extends Command
{
    protected $signature = 'media:clear-cache {--preset= : Only this preset handle} {--media= : Only this media id} {--force : Do not ask for confirmation}';

    protected $description = 'Delete cached image derivatives (originals are never touched)';

    public function handle(ClearMediaCache $clear): int
    {
        $preset = (string) $this->option('preset');
        $mediaId = (string) $this->option('media');

        $scope = match (true) {
            $mediaId !== '' => "the derivatives of media {$mediaId}",
            $preset !== '' => "all [{$preset}] derivatives",
            default => 'all cached image derivatives',
        };

        if (! $this->option('force') && $this->input->isInteractive()
            && ! $this->confirm("Delete {$scope}?")) {
            return self::FAILURE;
        }

        $removed = match (true) {
            $mediaId !== '' => $clear->forMedia(Media::withTrashed()->findOrFail((int) $mediaId)),
            $preset !== '' => $clear->forPreset($preset),
            default => $clear->all(),
        };

        $this->info("Removed {$removed} derivative file(s).");

        return self::SUCCESS;
    }
}
