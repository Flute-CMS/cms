@props([
    'src' => null,
    'alt' => '',
    'size' => null,
    'soft' => false,
    'variant' => 'default',
    'fallback' => null,
    'frame' => null,
])

@php
    $sizeMod = in_array((string) $size, ['sm', 'lg'], true) ? 'avatar--' . $size : '';
    $classes = trim(implode(' ', array_filter([
        'avatar',
        $sizeMod,
        filter_var($soft, FILTER_VALIDATE_BOOLEAN) ? 'avatar--soft' : null,
    ])));

    $fallbackVariant = in_array((string) $variant, ['default', 'accent', 'success', 'warning', 'danger'], true)
        ? (string) $variant : 'default';
    $fallbackText = $fallback ?? trim(strip_tags((string) $slot));
    // Names like "__Nick" or "[TAG]x" would show "_" or "[": take the first letter of the name, or no text at all.
    if ($fallbackText !== '' && !preg_match('/[\p{L}\p{N}]/u', $fallbackText)) {
        $fallbackText = preg_match('/[\p{L}\p{N}]/u', (string) $alt, $m) ? mb_strtoupper($m[0]) : '';
    }
@endphp

@if ($frame)
    <span {{ $attributes->merge(['class' => 'avatar-cos']) }}>
        <span class="{{ $classes }}">
            @if ($src)
                <img class="avatar__image" src="{{ $src }}" alt="{{ $alt }}" loading="lazy" decoding="async" />
            @else
                <span class="avatar__fallback avatar__fallback--{{ $fallbackVariant }}" @if ((string) $alt !== '') role="img" aria-label="{{ $alt }}" @endif>@if ($fallbackText === '')<x-icon path="sl.linear.user" aria-hidden="true" />@else{{ $fallbackText }}@endif</span>
            @endif
        </span>
        <img class="avatar-cos__frame" src="{{ $frame }}" alt="" aria-hidden="true" loading="lazy" decoding="async" />
    </span>
@else
    <span {{ $attributes->merge(['class' => $classes]) }}>
        @if ($src)
            <img class="avatar__image" src="{{ $src }}" alt="{{ $alt }}" loading="lazy" decoding="async" />
        @else
            <span class="avatar__fallback avatar__fallback--{{ $fallbackVariant }}" @if ((string) $alt !== '') role="img" aria-label="{{ $alt }}" @endif>@if ($fallbackText === '')<x-icon path="sl.linear.user" aria-hidden="true" />@else{{ $fallbackText }}@endif</span>
        @endif
    </span>
@endif
