@php
    /**
     * One announcement (welcome / what's new / page intro) as a native modal
     * <dialog>, shipped inert in a <template>: shell-onboarding.js opens it
     * once the page is idle, never over unsaved changes or another modal.
     * Closing it in any way marks it seen (POST /admin/onboarding/seen).
     *
     * @var array{id: string, layout: string, slides: list<array>, primary: ?array, secondary: ?array} $announce
     */
    $a = $announce;
    $count = count($a['slides']);
    $split = $a['layout'] === 'split';
    $scenes = $a['layout'] === 'scenes';
    $action = static function (?array $act, string $class, string $fallback): string {
        $label = e(__($act['label'] ?? $fallback));
        $href = (string) ($act['href'] ?? '');
        if ($href === '') {
            $surface = (string) ($act['surface'] ?? '');

            return '<button type="button" class="' . $class . '" data-announce-close'
                . ($surface !== '' ? ' data-flute-surface-open="' . e($surface) . '" data-surface-params=\'{"type":"modal"}\'' : '') . '>' . $label . '</button>';
        }
        $external = preg_match('#^https?://#i', $href) === 1 && !str_starts_with($href, (string) url('/'));

        return '<a class="' . $class . '" href="' . e($href) . '" data-announce-close'
            . ($external ? ' target="_blank" rel="noopener"' : '') . '>' . $label . '</a>';
    };
@endphp
<template data-flute-announce="{{ $a['id'] }}" @if ($a['pageIntro']) data-page-intro @endif>
    <dialog class="flute-announce flute-announce--{{ $scenes ? 'scenes' : ($split ? 'split' : 'media') }}" data-announce="{{ $a['id'] }}" tabindex="-1"
        data-count="{{ $count }}" data-seen-url="{{ url('/admin/onboarding/seen') }}" aria-labelledby="flute-announce-title-0">
        <button type="button" class="flute-announce__close" data-announce-close aria-label="{{ __('admin-onboarding.close') }}">
            <x-icon path="sl.linear.close-circle" />
        </button>
        @if (!$scenes)
        <div class="flute-announce__media" aria-hidden="true">
            @foreach ($a['slides'] as $i => $slide)
                <div class="flute-announce__layer @if ($i === 0) is-active @endif" data-announce-layer="{{ $i }}">
                    <span class="flute-onb-bg" data-onb-shader="{{ $slide['shader'] }}" data-onb-tone="{{ $slide['tone'] }}"></span>
                    @if ($slide['image'])
                        <picture class="flute-announce__shot">
                            @if ($slide['image']['avif'])
                                <source type="image/avif" srcset="{{ $slide['image']['avif'] }}">
                            @endif
                            <img src="{{ $slide['image']['webp'] }}" alt="" decoding="async">
                        </picture>
                    @endif
                </div>
            @endforeach
        </div>
        @endif
        @foreach ($a['slides'] as $i => $slide)
            <section class="flute-announce__slide" data-announce-slide="{{ $i }}" @if ($i > 0) hidden @endif
                @if ($count > 1) aria-roledescription="slide" aria-label="{{ __('admin-onboarding.slide', ['n' => $i + 1, 'total' => $count]) }}" @endif>
                <div class="flute-announce__copy">
                    <h2 class="flute-announce__title" id="flute-announce-title-{{ $i }}">{{ __($slide['title']) }}</h2>
                    <p class="flute-announce__text">{{ __($slide['text']) }}</p>
                    @if ($slide['scenes'] !== [])
                        <ul class="flute-announce__scenes">
                            @foreach ($slide['scenes'] as $scene)
                                <li>
                                    @include($scene['view'])
                                    <p><b>{{ __($scene['title']) }}</b> {{ __($scene['text']) }}</p>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    @if ($slide['features'] !== [])
                        <ul class="flute-announce__features">
                            @foreach ($slide['features'] as $feature)
                                <li>
                                    <x-icon path="{{ $feature['icon'] }}" class="flute-announce__glyph" />
                                    <span><b>{{ __($feature['title']) }}</b> {{ __($feature['text']) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </section>
        @endforeach
        <footer class="flute-announce__foot">
            @if ($count > 1)
                <div class="flute-announce__dots" aria-hidden="true">
                    @for ($i = 0; $i < $count; $i++)
                        <span class="flute-announce__dot @if ($i === 0) is-active @endif"></span>
                    @endfor
                </div>
            @endif
            <div class="flute-announce__actions">
                @if ($count > 1)
                    <button type="button" class="flute-ui-button flute-ui-button--ghost" data-announce-skip>{{ __('admin-onboarding.skip') }}</button>
                    <button type="button" class="flute-ui-button" data-announce-back hidden>{{ __('admin-onboarding.back') }}</button>
                    <button type="button" class="flute-ui-button flute-ui-button--primary" data-announce-next>{{ __('admin-onboarding.next') }}</button>
                    <span data-announce-last hidden>{!! $action($a['primary'], 'flute-ui-button flute-ui-button--primary', 'admin-onboarding.got_it') !!}</span>
                @else
                    @if ($a['secondary'])
                        {!! $action($a['secondary'], 'flute-ui-button', 'admin-onboarding.close') !!}
                    @endif
                    {!! $action($a['primary'], 'flute-ui-button flute-ui-button--primary', 'admin-onboarding.got_it') !!}
                @endif
            </div>
        </footer>
    </dialog>
</template>
