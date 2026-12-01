@props([
    'orientation' => 'horizontal',
    'variant' => 'default',
])

@php
    $orientation = $orientation === 'vertical' ? 'vertical' : 'horizontal';
    $variant = in_array((string) $variant, ['default', 'secondary', 'tertiary'], true)
        ? (string) $variant : 'default';
    $line = "separator separator--{$orientation} separator--{$variant}";
    $labelled = trim((string) ($slot ?? '')) !== '';

    // Horizontal rules are w-full, so their lines need a wrapper to flex; vertical rules grow in place.
    $lineHtml = $orientation === 'vertical'
        ? '<div class="' . $line . ' separator__line" aria-hidden="true"></div>'
        : '<div class="separator__line" aria-hidden="true"><div class="' . $line . '"></div></div>';
@endphp

@if ($labelled)
    <div {{ $attributes->merge(['class' => "separator__container separator__container--{$orientation}"]) }}
        role="separator" aria-orientation="{{ $orientation }}" data-slot="separator" data-orientation="{{ $orientation }}">
        {!! $lineHtml !!}
        <span class="separator__content separator__content--{{ $orientation }}">{{ $slot }}</span>
        {!! $lineHtml !!}
    </div>
@else
    <div {{ $attributes->merge(['class' => $line]) }}
        role="separator" aria-orientation="{{ $orientation }}" data-slot="separator" data-orientation="{{ $orientation }}"></div>
@endif
