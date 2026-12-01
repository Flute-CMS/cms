{{-- Shared section header: eyebrow, title, subtitle. $block = BEM prefix kept for
     themes that style `.fs-<block>__title`; $tag = heading level (hero: h1). --}}
@php
    $tag = in_array($tag ?? null, ['h1', 'h2', 'h3'], true) ? $tag : 'h2';
    $eyebrow = trim((string) ($settings['eyebrow'] ?? ''));
    $title = trim((string) ($settings['title'] ?? ''));
    $subtitle = trim((string) ($settings['subtitle'] ?? ''));
@endphp
@if ($eyebrow !== '' || $title !== '' || $subtitle !== '')
    <header class="fs-head fs-{{ $block }}__head">
        @if ($eyebrow !== '')
            <p class="fs-head__eyebrow" data-fs-slot="eyebrow">{{ $eyebrow }}</p>
        @endif
        @if ($title !== '')
            <{{ $tag }} class="fs-head__title fs-{{ $block }}__title" data-fs-slot="title">{{ $title }}</{{ $tag }}>
        @endif
        @if ($subtitle !== '')
            <p class="fs-head__subtitle fs-{{ $block }}__subtitle" data-fs-slot="text">{{ $subtitle }}</p>
        @endif
    </header>
@endif
