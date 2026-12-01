@php
    /**
     * Hidden with the setup checklist, or for good by Hide (shell-onboarding.js sets the seen key).
     *
     * @var \Flute\Admin\UI\Schema\Component $component
     */
    $id = $component->getId();
    $cards = (array) $component->getProp('cards', []);
    $guide = (string) $component->getProp('guide', '');
@endphp
<section class="flute-tutorials" @if ($id) data-flute-component="{{ $id }}" @endif data-tutorials
    data-seen-url="{{ url('/admin/onboarding/seen') }}" aria-labelledby="flute-tutorials-title">
    <header class="flute-tutorials__head">
        <h2 class="flute-tutorials__title" id="flute-tutorials-title">{{ __('admin-onboarding.tutorials.title') }}</h2>
        <a class="flute-tutorials__more" href="{{ $guide }}" target="_blank" rel="noopener">
            {{ __('admin-onboarding.tutorials.all') }} <x-icon path="sl.linear.arrow-right-up" />
        </a>
        <button type="button" class="flute-tutorials__more" data-tutorials-hide>{{ __('admin-onboarding.tutorials.hide') }}</button>
    </header>
    <div class="flute-tutorials__grid">
        @foreach ($cards as $card)
            @php $img = $card['image']; @endphp
            {{-- The whole card is the title's link; a guide next to a section is a second link above it. --}}
            <article class="flute-tutorials__card">
                <span class="flute-tutorials__media" aria-hidden="true">
                    <span class="flute-onb-bg" data-onb-shader="{{ $card['shader'] }}" data-onb-tone="{{ $card['tone'] }}"></span>
                    <picture>
                        <source type="image/avif" srcset="{{ asset($img . '.avif') }}">
                        <img src="{{ asset($img . '.webp') }}" alt="" loading="lazy" decoding="async">
                    </picture>
                </span>
                <a class="flute-tutorials__label" href="{{ $card['href'] }}"
                    @if ($card['external']) target="_blank" rel="noopener" @elseif (!str_contains($card['href'], '/admin/')) hx-boost="false" @endif>
                    <b>{{ __('admin-onboarding.tutorials.' . $card['key'] . '.title') }}</b>
                    <x-icon path="{{ $card['external'] ? 'sl.linear.arrow-right-up' : 'sl.linear.arrow-right' }}" class="flute-tutorials__glyph" />
                </a>
                <span class="flute-tutorials__text">{{ __('admin-onboarding.tutorials.' . $card['key'] . '.text') }}</span>
                @if (!empty($card['docs']))
                    <a class="flute-tutorials__docs" href="{{ $card['docs'] }}" target="_blank" rel="noopener">
                        {{ __('admin-onboarding.tutorials.guide') }} <x-icon path="sl.linear.arrow-right-up" />
                    </a>
                @endif
            </article>
        @endforeach
    </div>
</section>
