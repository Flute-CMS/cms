@php
    $src = (string) ($settings['image'] ?? '');
    $ratio = in_array($settings['ratio'] ?? 'auto', ['auto', '16-9', '4-3', '1-1', '3-4'], true)
        ? $settings['ratio']
        : 'auto';
    $fit = ($settings['fit'] ?? 'cover') === 'contain' ? 'contain' : 'cover';
    $href = (string) ($settings['href'] ?? '');
    $focus = media_focus($src);
@endphp
@if ($src !== '')
    <figure class="fs-image__frame" data-fs-slot="media" data-fs-ratio="{{ $ratio }}" data-fs-fit="{{ $fit }}">
        @if ($href !== '')
            <a hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true" href="{{ $href }}">
        @endif
        <img class="fs-image__img" src="{{ asset($src) }}" alt="{{ $settings['alt'] ?? '' }}" loading="lazy"
            decoding="async" @if ($focus !== '') style="object-position: {{ $focus }}" @endif>
        @if ($href !== '')
            </a>
        @endif
    </figure>
@else
    {{-- Every leaf primitive must show something rather than nothing when
         unconfigured (ui.embed's "unsupported" notice is the same contract). --}}
    <p class="fs-image__empty" data-fs-slot="media">{{ __('sections.catalog.ui_image.empty') }}</p>
@endif
