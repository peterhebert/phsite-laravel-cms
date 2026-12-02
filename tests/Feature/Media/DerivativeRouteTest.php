<?php

declare(strict_types=1);

use App\Models\Media;
use App\Models\SiteSettings;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    mediaFixtures();
});

it('lazily renders and caches a derivative with safe headers', function (): void {
    $media = Media::factory()->image(1000, 500)->create();

    $url = $media->publicUrl('medium');
    $signature = explode('?v=', $url)[1];

    $response = $this->get($url)->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('image/png')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('Content-Disposition'))->toContain('inline')
        ->and(trim((string) $response->headers->get('ETag'), '"'))->toBe($signature)
        ->and($response->headers->get('Cache-Control'))->toContain('max-age=31536000')->toContain('immutable');

    $files = Storage::disk('media_cache')->allFiles();
    expect($files)->toBe(["{$media->id}/medium-{$signature}.png"]);

    Storage::disk('media_cache')->put($files[0], 'sentinel');
    $this->get($url)->assertOk();
    expect(Storage::disk('media_cache')->get($files[0]))->toBe('sentinel');
});

it('uses a short cache lifetime when the version does not match', function (): void {
    $media = Media::factory()->image(1000, 500)->create();

    $this->get("/media/{$media->id}/medium/photo.png?v=wrong")->assertOk()
        ->assertHeader('Cache-Control', 'max-age=300, public');
    $this->get("/media/{$media->id}/medium/photo.png")->assertOk()
        ->assertHeader('Cache-Control', 'max-age=300, public');
});

it('ignores the file name', function (): void {
    $media = Media::factory()->image(1000, 500)->create();

    $this->get("/media/{$media->id}/medium/anything-at-all.jpg")->assertOk();
    expect($this->get("/media/{$media->id}/medium/..%2f..%2fetc%2fpasswd")->getStatusCode())->toBeIn([200, 404]);
});

it('serves passthrough derivatives from the original', function (): void {
    $media = Media::factory()->image(300, 200)->create();

    $this->get($media->publicUrl('medium'))->assertOk()->assertHeader('Content-Type', 'image/png');

    expect(Storage::disk('media_cache')->allFiles())->toBeEmpty();
});

it('hides unpublished, trashed and external media from guests', function (): void {
    $unpublished = Media::factory()->image(1000, 500)->unpublished()->create();
    $trashed = Media::factory()->image(1000, 500)->create();
    $trashed->delete();
    $external = Media::factory()->external('https://cdn.example.com/a.jpg')->create();

    $this->get("/media/{$unpublished->id}/medium/x.png")->assertNotFound();
    $this->get("/media/{$trashed->id}/medium/x.png")->assertNotFound();
    $this->get("/media/{$external->id}/medium/x.png")->assertNotFound();

    $this->actingAs(User::factory()->admin()->create())
        ->get("/media/{$unpublished->id}/medium/x.png")->assertOk();
});

it('404s unknown sizes and redirects original', function (): void {
    $media = Media::factory()->image(1000, 500)->create();

    $this->get("/media/{$media->id}/nope/x.png")->assertNotFound();
    $this->get("/media/{$media->id}/Bad-Size/x.png")->assertNotFound();
    $this->get("/media/{$media->id}/original/x.png")->assertRedirect($media->originalUrl());

    $settings = SiteSettings::get();
    $settings->image_sizes = array_diff_key($settings->image_sizes, ['small' => 1]);
    $settings->save();

    $this->get("/media/{$media->id}/small/x.png")->assertNotFound();
});

it('404s non-raster and oversized media without a stack trace', function (): void {
    $pdf = Media::factory()->create(['mime_type' => 'application/pdf', 'path' => 'doc.pdf']);
    Storage::disk('media')->put('doc.pdf', '%PDF-1.4');
    $big = Media::factory()->image(100, 100)->create();
    config(['media.max_pixels' => 50]);

    $this->get("/media/{$pdf->id}/medium/doc.pdf")->assertNotFound();
    $this->get("/media/{$big->id}/medium/x.png")->assertNotFound();
});
