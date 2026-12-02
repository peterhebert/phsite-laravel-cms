<?php

declare(strict_types=1);

use App\Actions\Media\ClearMediaCache;
use App\Models\Media;
use App\Services\Media\ImageDerivativeService;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    mediaFixtures();

    $service = app(ImageDerivativeService::class);
    $this->a = Media::factory()->image(1000, 500)->create();
    $this->b = Media::factory()->image(1000, 500)->create();
    foreach ([$this->a, $this->b] as $media) {
        $service->ensure($media, $service->presets()['thumb']);
        $service->ensure($media, $service->presets()['small']);
    }
});

it('removes one preset only', function (): void {
    $this->artisan('media:clear-cache', ['--preset' => 'thumb', '--force' => true])->assertExitCode(0);

    $files = Storage::disk('media_cache')->allFiles();
    expect($files)->toHaveCount(2)
        ->and(collect($files)->every(fn (string $f): bool => str_contains($f, '/small-')))->toBeTrue();
    Storage::disk('media')->assertExists($this->a->path);
});

it('removes one media folder only', function (): void {
    $this->artisan('media:clear-cache', ['--media' => $this->a->id, '--force' => true])->assertExitCode(0);

    expect(Storage::disk('media_cache')->allFiles())->toHaveCount(2)
        ->and(Storage::disk('media_cache')->exists("{$this->b->id}"))->toBeTrue();
});

it('removes everything with --force and never the originals', function (): void {
    $this->artisan('media:clear-cache', ['--force' => true])->assertExitCode(0);

    expect(Storage::disk('media_cache')->allFiles())->toBeEmpty();
    Storage::disk('media')->assertExists($this->a->path);
});

it('asks for confirmation without --force', function (): void {
    $this->artisan('media:clear-cache')->expectsConfirmation('Delete all cached image derivatives?', 'no')->assertExitCode(1);

    expect(Storage::disk('media_cache')->allFiles())->toHaveCount(4);

    $this->artisan('media:clear-cache')->expectsConfirmation('Delete all cached image derivatives?', 'yes')->assertExitCode(0);

    expect(Storage::disk('media_cache')->allFiles())->toBeEmpty();
});

it('exposes the action API', function (): void {
    $action = app(ClearMediaCache::class);

    expect($action->forPreset('thumb'))->toBe(2)
        ->and($action->forMedia($this->a))->toBe(1)
        ->and($action->all())->toBe(1);
});
