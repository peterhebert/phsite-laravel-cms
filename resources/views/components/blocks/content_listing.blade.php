@props(['data'])

<ul class="content-listing space-y-4">
    @foreach ($data['items'] ?? [] as $item)
        <li>
            <a href="{{ $item['url'] }}" class="text-lg font-semibold text-blue-600 hover:underline">{{ $item['title'] }}</a>
            @if (filled($item['excerpt'] ?? null))
                <p class="text-gray-700">{{ $item['excerpt'] }}</p>
            @endif
        </li>
    @endforeach
</ul>
