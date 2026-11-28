@props(['data'])

@php
    $media = $data['media'] ?? null;
    $imageUrl = $media?->publicUrl($data['image_size'] ?? 'large');
    $centered = ($data['alignment'] ?? 'center') === 'center';
    $hasButton = filled($data['button_label'] ?? null) && \App\Rules\SafeLink::isSafe($data['button_url'] ?? null);
@endphp

<section class="hero relative overflow-hidden rounded-lg bg-gray-900 text-white">
    @if ($imageUrl)
        <img src="{{ $imageUrl }}" alt="{{ $data['alt'] ?? '' }}" loading="eager" class="absolute inset-0 h-full w-full object-cover opacity-50">
    @endif
    <div class="relative px-6 py-16 {{ $centered ? 'text-center' : 'text-left' }}">
        <h2 class="text-4xl font-bold">{{ $data['heading'] }}</h2>
        @if (filled($data['subheading'] ?? null))
            <p class="mt-4 text-xl">{{ $data['subheading'] }}</p>
        @endif
        @if ($hasButton)
            <a href="{{ $data['button_url'] }}" class="mt-8 inline-block rounded bg-white px-6 py-3 font-semibold text-gray-900">{{ $data['button_label'] }}</a>
        @endif
    </div>
</section>
