@props([
    // override the rendered tag; rich text usually lands in a div or an article
    'as' => 'div',
])

@php
    // whitelist the tag (dynamic tag name goes straight into markup)
    $tag = preg_match('/^[a-z][a-z0-9]*$/', (string) $as) ? (string) $as : 'div';
@endphp

<{{ $tag }} {{ $attributes->merge(['class' => 'typography-prose']) }}>{{ $slot }}</{{ $tag }}>
