@if ($blocks !== [])
    <div class="content-blocks space-y-12">
        @foreach ($blocks as $block)
            <x-dynamic-component :component="$block['component']" :data="$block['data']" />
        @endforeach
    </div>
@endif
