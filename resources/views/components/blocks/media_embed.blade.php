@props(['data'])

@php
    $media = $data['media'] ?? null;
    $imageUrl = $media?->publicUrl($data['size'] ?? 'medium');
    $url = $data['url'] ?? null;
    $embed = $data['embed'] ?? null;
@endphp

<figure class="media-embed">
    @if (($data['source'] ?? null) === 'media')
        @if ($imageUrl)
            <img src="{{ $imageUrl }}" alt="{{ $data['alt'] ?? '' }}" loading="lazy" decoding="async" class="mx-auto h-auto max-w-full">
        @endif
    @elseif ($embed)
        <div class="aspect-video">
            <iframe src="{{ $embed }}" class="h-full w-full" loading="lazy" referrerpolicy="strict-origin-when-cross-origin" sandbox="allow-scripts allow-same-origin allow-presentation" allowfullscreen title="{{ $data['caption'] ?? 'Embedded video' }}"></iframe>
        </div>
    @elseif (\App\Rules\SafeLink::isSafe($url))
        <a href="{{ $url }}" rel="noopener noreferrer" class="text-blue-600 underline">{{ $url }}</a>
    @endif
    @if (filled($data['caption'] ?? null))
        <figcaption class="mt-2 text-center text-sm text-gray-600">{{ $data['caption'] }}</figcaption>
    @endif
</figure>
