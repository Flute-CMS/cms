@php
    $class = \Flute\Core\Modules\Sections\Sections\Catalog\SliderSection::class;
    $slides = array_values(array_filter(
        is_array($settings['slides'] ?? null) ? $settings['slides'] : [],
        static fn($slide) => is_array($slide) && trim((string) ($slide['image'] ?? '')) !== '',
    ));
    $autoplay = in_array($settings['autoplay'] ?? '6', $class::AUTOPLAY, true) ? $settings['autoplay'] : '6';
    $thumbs = ($settings['nav'] ?? 'bars') === 'thumbs';
    $many = count($slides) > 1;
    $turns = $many && $autoplay !== '0';
@endphp
{{-- The frame stays when no slide has a picture yet: the editor keeps a block to select, as gallery does. --}}
<div class="fs-slider__inner">
@if ($slides !== [])
    <div class="fs-slider__frame" data-fs-scroller data-fs-slider @if ($many) tabindex="0" @endif
        @if ($turns) data-fs-autoplay="{{ $autoplay }}" style="--fs-autoplay: {{ $autoplay }}s" @endif aria-roledescription="carousel">
        <div class="fs-slider__stage">
        <div class="fs-slider__track" data-fs-track data-fs-slot="items">
            @foreach ($slides as $i => $slide)
                @php
                    $focus = media_focus((string) $slide['image']);
                    $label = trim((string) ($slide['cta_label'] ?? ''));
                    $url = trim((string) ($slide['cta_url'] ?? ''));
                    $badge = trim((string) ($slide['badge'] ?? ''));
                @endphp
                <figure class="fs-slider__slide" data-fs-slot="card" aria-roledescription="slide" @if ($i === 0) data-fs-current @endif
                    aria-label="{{ $i + 1 }} / {{ count($slides) }}">
                    <img class="fs-slider__img" src="{{ asset($slide['image']) }}" alt="" draggable="false" @if ($i > 0) loading="lazy" @endif decoding="async"
                        @if ($focus !== '') style="object-position: {{ $focus }}" @endif>
                    @if ($badge !== '' || !empty($slide['title']) || !empty($slide['text']) || ($label !== '' && $url !== ''))
                        <figcaption class="fs-slider__body">
                            @if ($badge !== '')
                                <span class="fs-slider__badge">{{ $badge }}</span>
                            @endif
                            @if (!empty($slide['title']))
                                <h3 class="fs-slider__title">{{ $slide['title'] }}</h3>
                            @endif
                            @if (!empty($slide['text']))
                                <p class="fs-slider__text">{{ $slide['text'] }}</p>
                            @endif
                            @if ($label !== '' && $url !== '')
                                <a hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true" class="fs-button" href="{{ $url }}">{{ $label }}</a>
                            @endif
                        </figcaption>
                    @endif
                </figure>
            @endforeach
        </div>
        @if ($many)
            <div class="fs-slider__hud">
                <span class="fs-slider__count" aria-hidden="true"><b data-fs-at>01</b> / {{ str_pad((string) count($slides), 2, '0', STR_PAD_LEFT) }}</span>
                @if ($turns)
                    <button type="button" class="fs-slider__pause" data-fs-pause aria-pressed="false"
                        aria-label="{{ __('sections.catalog.slider.pause') }}" data-fs-label-on="{{ __('sections.catalog.slider.play') }}"
                        data-fs-label-off="{{ __('sections.catalog.slider.pause') }}">
                        <x-icon path="sl.bold.pause" class="fs-slider__pause-off" aria-hidden="true" />
                        <x-icon path="sl.bold.play" class="fs-slider__pause-on" aria-hidden="true" />
                    </button>
                @endif
            </div>
            @include('sections::partials.arrows')
        @endif
        </div>
        @if ($many)
            <div class="fs-slider__dots @if ($thumbs) is-thumbs @endif" data-fs-dots>
                @foreach ($slides as $i => $slide)
                    <button type="button" class="fs-slider__dot" data-fs-goto="{{ $i }}"
                        aria-label="{{ __('sections.catalog.slider.goto', ['n' => $i + 1]) }}" @if ($i === 0) aria-current="true" @endif>
                        @if ($thumbs)
                            <img class="fs-slider__thumb" src="{{ asset($slide['image']) }}" alt="" loading="lazy" decoding="async" draggable="false">
                            @if (!empty($slide['title']))
                                <span class="fs-slider__thumb-title">{{ $slide['title'] }}</span>
                            @endif
                        @endif
                        <span class="fs-slider__fill" aria-hidden="true"></span>
                    </button>
                @endforeach
            </div>
        @endif
    </div>
@endif
</div>
