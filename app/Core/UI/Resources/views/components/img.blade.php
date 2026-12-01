@props(['src' => null, 'alt' => '', 'sizes' => '100vw', 'loading' => 'lazy', 'decoding' => 'async'])

@php
    $picture = $src ? \Flute\Core\Support\Media\ImageVariants::of((string) $src) : null;
    $loading = in_array((string) $loading, ['lazy', 'eager'], true) ? (string) $loading : 'lazy';
    $decoding = in_array((string) $decoding, ['async', 'sync', 'auto'], true) ? (string) $decoding : 'async';
    $sizes = (string) $sizes;
    $sets = $picture['srcset'] ?? [];
    $webp = $sets['image/webp'] ?? null;
    $img = [
        'src' => $picture['src'] ?? (preg_match('#\A(?:[a-z][a-z0-9+.-]*:|/)#i', (string) $src) === 1 || !function_exists('url') ? $src : url((string) $src)->get()),
        'srcset' => $webp,
        'sizes' => $webp ? $sizes : null,
        'width' => $picture['width'] ?? null,
        'height' => $picture['height'] ?? null,
    ];
    // The lightbox opens what the img shows (`currentSrc`), a copy; it should open the original.
    if ($attributes->has('data-lightbox') && !$attributes->has('data-lightbox-src') && $webp) {
        $img['data-lightbox-src'] = $img['src'];
    }
@endphp

@if ($src)
    @if (isset($sets['image/avif']))<picture class="img-variants"><source type="image/avif" srcset="{{ $sets['image/avif'] }}" sizes="{{ $sizes }}">@endif<img {{ $attributes->merge(array_filter($img, static fn ($v) => $v !== null)) }} alt="{{ $alt }}" loading="{{ $loading }}" decoding="{{ $decoding }}">@if (isset($sets['image/avif']))</picture>@endif
@endif
