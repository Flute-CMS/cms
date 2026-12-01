@php
    $images = array_values(array_filter(
        is_array($settings['images'] ?? null) ? $settings['images'] : [],
        static fn($image) => is_array($image) && trim((string) ($image['image'] ?? '')) !== '',
    ));
    $strip = ($variant ?? 'default') === 'strip';
    $visible = max(0, (int) ($settings['visible'] ?? 8));
    $shown = $strip || $visible === 0 ? $images : array_slice($images, 0, $visible);
    $rest = $strip || $visible === 0 ? [] : array_slice($images, $visible);
    $group = 'fs-gallery-' . substr(md5((string) json_encode($images)), 0, 10);
@endphp
<div class="fs-gallery__inner">
    @include('sections::partials.head', ['settings' => $settings, 'block' => 'gallery'])
    @if ($images !== [])
        <div class="fs-gallery__frame" @if ($strip) data-fs-scroller @endif>
            <div class="fs-gallery__grid" data-fs-slot="items" @if ($strip) data-fs-track @endif>
                @foreach ($shown as $image)
                    @include('sections::sections.partials.gallery-item', ['image' => $image, 'group' => $group])
                @endforeach
            </div>
            @if ($strip)
                @include('sections::partials.arrows')
            @endif
        </div>
        @if ($rest !== [])
            <details class="fs-gallery__more">
                <summary class="fs-button" data-fs-style="secondary">{{ __('sections.catalog.gallery.more', ['count' => count($rest)]) }}</summary>
                <div class="fs-gallery__grid">
                    @foreach ($rest as $image)
                        @include('sections::sections.partials.gallery-item', ['image' => $image, 'group' => $group])
                    @endforeach
                </div>
            </details>
        @endif
    @endif
</div>
