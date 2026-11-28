@props(['data'])

@php
    $primary = ($data['style'] ?? 'primary') === 'primary';
    $hasButton = filled($data['button_label'] ?? null) && \App\Rules\SafeLink::isSafe($data['button_url'] ?? null);
@endphp

<section class="call-to-action rounded-lg bg-gray-100 px-6 py-10 text-center">
    <h2 class="text-2xl font-bold">{{ $data['heading'] }}</h2>
    @if (filled($data['text'] ?? null))
        <p class="mt-3 text-gray-700">{{ $data['text'] }}</p>
    @endif
    @if ($hasButton)
        <a href="{{ $data['button_url'] }}" class="mt-6 inline-block rounded px-6 py-3 font-semibold {{ $primary ? 'bg-blue-600 text-white' : 'bg-white text-blue-600 ring-1 ring-blue-600' }}">{{ $data['button_label'] }}</a>
    @endif
</section>
