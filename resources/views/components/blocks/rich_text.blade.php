@props(['data'])

{{-- Raw output is safe only because the body was purified on save (spec 03 section 4.4). --}}
<div class="rich-text prose max-w-none">{!! $data['body'] !!}</div>
