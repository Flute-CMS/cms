@props([
    'variant' => 'default',
    'title' => null,
    'subtitle' => null,
    'footerText' => null,
    'withoutPadding' => false,
    'headerClass' => '',
    'bodyClass' => '',
    'footerClass' => '',
])

@php
    $variant = in_array((string) $variant, ['default', 'secondary', 'tertiary', 'transparent'], true)
        ? (string) $variant : 'default';
    $rootStyle = filter_var($withoutPadding, FILTER_VALIDATE_BOOLEAN) ? 'padding:0' : null;
@endphp

<article {{ $attributes->merge(['class' => 'card card--' . $variant, 'style' => $rootStyle]) }}>
    @isset($header)
        <div class="card__header {{ $headerClass }}">
            {{ $header }}
        </div>
    @elseif ($title || $subtitle)
        <div class="card__header {{ $headerClass }}">
            @if ($title)
                <h5 class="card__title">{{ $title }}</h5>
            @endif
            @if ($subtitle)
                <p class="card__description">{{ $subtitle }}</p>
            @endif
        </div>
    @endisset

    <div class="card__content {{ $bodyClass }}">
        {{ $slot }}
    </div>

    @isset($footer)
        <div class="card__footer {{ $footerClass }}">
            {{ $footer }}
        </div>
    @elseif ($footerText)
        <div class="card__footer {{ $footerClass }}">
            {{ $footerText }}
        </div>
    @endisset
</article>
