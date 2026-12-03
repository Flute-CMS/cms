@php
    /**
     * Colour schemes of a theme. Each variant: {label|name, colors?: list<string>, image?: string}.
     * Local skins pass colors from presets/skin; catalogue themes pass what the API sends.
     * @var list<array<string, mixed>> $variants
     */
@endphp
<section class="mp-section">
    <h2 class="mp-section__title">{{ __('admin-marketplace.labels.variants', ['count' => count($variants)]) }}</h2>
    <ul class="mp-variants">
        @foreach($variants as $variant)
            @php
                $colors = array_values(array_filter((array) ($variant['colors'] ?? []), static fn($c) => is_string($c) && preg_match('/^#[0-9a-f]{3,8}$/i', $c)));
                $label = (string) ($variant['label'] ?? $variant['name'] ?? '');
            @endphp
            <li class="mp-variant">
                <span class="mp-variant__swatch" aria-hidden="true">
                    @foreach(array_slice($colors, 0, 4) as $color)
                        <span style="--swatch-color: {{ $color }}"></span>
                    @endforeach
                </span>
                <span class="mp-variant__label">{{ __($label) }}</span>
            </li>
        @endforeach
    </ul>
</section>
