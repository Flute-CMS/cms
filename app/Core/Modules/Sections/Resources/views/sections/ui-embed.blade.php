@php
    $src = (string) ($data['src'] ?? '');
    $ratio = in_array($settings['ratio'] ?? '16-9', ['16-9', '4-3', '1-1'], true) ? $settings['ratio'] : '16-9';
@endphp
@if ($src !== '')
    <div class="fs-embed__frame" data-fs-ratio="{{ $ratio }}">
        <iframe class="fs-embed__iframe" src="{{ $src }}" title="{{ $settings['title'] ?? '' }}" loading="lazy"
            referrerpolicy="strict-origin-when-cross-origin"
            allow="accelerometer; autoplay; clipboard-write; encrypted-media; picture-in-picture; fullscreen"
            allowfullscreen></iframe>
    </div>
@elseif (trim((string) ($settings['url'] ?? '')) === '')
    <p class="fs-embed__unsupported">{{ __('sections.catalog.ui_embed.empty') }}</p>
@else
    <p class="fs-embed__unsupported">{{ __('sections.catalog.ui_embed.unsupported') }}</p>
@endif
