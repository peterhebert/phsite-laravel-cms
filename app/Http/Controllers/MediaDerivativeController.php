<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\UnprocessableImageException;
use App\Models\Media;
use App\Models\SiteSettings;
use App\Models\User;
use App\Services\Media\ImageDerivativeService;
use App\Support\Media\ImagePreset;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams on-demand image derivatives (spec 05 section 3.4). `$filename` is cosmetic and never
 * reaches the filesystem: the path is built from the media id, a validated handle and the signature.
 */
class MediaDerivativeController extends Controller
{
    public function __invoke(Request $request, ImageDerivativeService $derivatives, Media $media, string $size, string $filename): StreamedResponse|RedirectResponse|Response
    {
        $user = $request->user();

        if (! $media->is_published && ! ($user instanceof User && $user->canAccessPanel(Filament::getPanel('admin')))) {
            abort(404);
        }

        if ($media->is_external || ! $media->isImage()) {
            abort(404);
        }

        if ($size === 'original') {
            return redirect()->away((string) $media->originalUrl());
        }

        if (preg_match(ImagePreset::HANDLE_PATTERN, $size) !== 1) {
            abort(404);
        }

        $preset = SiteSettings::get()->preset($size);

        if ($preset === null) {
            abort(404);
        }

        try {
            $path = $derivatives->ensure($media, $preset);
        } catch (UnprocessableImageException) {
            abort(404);
        }

        $signature = $derivatives->signature($media, $preset);
        $passthrough = $path === $media->path;
        $disk = Storage::disk($passthrough ? $media->disk : (string) config('media.cache_disk'));
        $mime = $passthrough ? (string) $media->mime_type : $this->mimeFor($derivatives->extension($media));

        $response = response()->stream(function () use ($disk, $path): void {
            $stream = $disk->readStream($path);

            if (is_resource($stream)) {
                fpassthru($stream);
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ]);

        $response->setEtag($signature);
        $response->setPublic();
        $response->setMaxAge($request->query('v') === $signature ? 31536000 : 300);

        if ($request->query('v') === $signature) {
            $response->headers->addCacheControlDirective('immutable');
        }

        return $response;
    }

    private function mimeFor(string $extension): string
    {
        return match ($extension) {
            'jpg' => 'image/jpeg',
            'webp' => 'image/webp',
            default => 'image/png',
        };
    }
}
