@php
    $items = array_values(array_filter(
        is_array($settings['items'] ?? null) ? $settings['items'] : [],
        static fn($item) => is_array($item) && trim((string) ($item['text'] ?? '')) !== '',
    ));
    $strip = ($variant ?? 'default') === 'strip';
@endphp
<div class="fs-testimonials__inner">
    @include('sections::partials.head', ['settings' => $settings, 'block' => 'testimonials'])
    @if ($items !== [])
        <div class="fs-testimonials__frame" @if ($strip) data-fs-scroller @endif>
            <div class="fs-testimonials__grid" data-fs-slot="items" @if ($strip) data-fs-track @endif>
                @foreach ($items as $item)
                    <figure class="fs-testimonials__item" data-fs-slot="card">
                        <blockquote class="fs-testimonials__text">{{ $item['text'] }}</blockquote>
                        @if (!empty($item['name']) || !empty($item['caption']))
                            <figcaption class="fs-testimonials__who">
                                @if (!empty($item['image']))
                                    <img class="fs-testimonials__avatar" src="{{ asset($item['image']) }}" alt="" loading="lazy" decoding="async">
                                @endif
                                <span class="fs-testimonials__names">
                                    @if (!empty($item['name']))
                                        <span class="fs-testimonials__name">{{ $item['name'] }}</span>
                                    @endif
                                    @if (!empty($item['caption']))
                                        <span class="fs-testimonials__caption">{{ $item['caption'] }}</span>
                                    @endif
                                </span>
                            </figcaption>
                        @endif
                    </figure>
                @endforeach
            </div>
            @if ($strip)
                @include('sections::partials.arrows')
            @endif
        </div>
    @endif
</div>
