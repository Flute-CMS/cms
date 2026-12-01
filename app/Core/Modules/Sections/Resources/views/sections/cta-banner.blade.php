@php
    // bg_color validated on write (hex); regex here is a secondary barrier.
    $bgStyle = '';
    if (!empty($settings['bg_color']) && preg_match('/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/i', (string) $settings['bg_color']) === 1) {
        $hex = ltrim(strtolower((string) $settings['bg_color']), '#');
        $hex = strlen($hex) === 3 ? preg_replace('/(.)/', '$1$1', $hex) : $hex;
        [$r, $g, $b] = array_map(static fn($c) => hexdec($c) / 255, str_split($hex, 2));
        // Text colour follows the picked background, whatever the scheme.
        $ink = 0.2126 * $r + 0.7152 * $g + 0.0722 * $b < 0.5 ? '#fff' : '#111';
        $bgStyle = ' style="background-color:#' . $hex . ';color:' . $ink . ';--fs-muted:color-mix(in srgb,' . $ink
            . ' 72%,transparent)"';
    }
@endphp
<div class="fs-cta-banner__inner @if(!empty($settings['accent']) && $bgStyle === '') is-accent @endif" data-fs-slot="panel"{!! $bgStyle !!}>
    @include('sections::partials.head', ['settings' => $settings, 'block' => 'cta-banner'])
    @if (!empty($settings['cta_label']) && !empty($settings['cta_url']))
        <div class="fs-cta-banner__actions" data-fs-slot="actions">
            <a hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true" class="fs-cta-banner__cta" href="{{ $settings['cta_url'] }}">{{ $settings['cta_label'] }}</a>
        </div>
    @endif
</div>
