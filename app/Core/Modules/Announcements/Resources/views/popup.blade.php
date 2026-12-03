<x-modal inline id="site-announce-popup" size="sm" :title="$a['title'] !== '' ? $a['title'] : null"
    class="site-announce-popup site-announce-popup--{{ $a['style'] }}" data-site-announce="{{ $a['token'] }}"
    data-site-announce-type="popup" data-scope="{{ $a['scope'] }}" data-trigger="{{ $a['trigger'] }}"
    data-delay="{{ $a['delay'] }}" data-frequency="{{ $a['frequency'] }}"
    data-countdown-at="{{ $a['countdownAt'] }}" data-after-text="{{ $a['afterText'] }}"
    data-ends-at="{{ $a['endsAt'] }}" aria-label="{{ $a['title'] !== '' ? $a['title'] : __('announcements.region') }}">
    @if ($a['image'])
        <img class="site-announce-popup__image" src="{{ $a['image'] }}" alt="" loading="lazy">
    @elseif ($a['icon'])
        <x-icon :path="$a['icon']" class="site-announce-popup__icon" />
    @endif
    @if ($a['link'])
        <a class="site-announce-popup__text site-announce-popup__link" href="{{ $a['link'] }}"
            data-site-announce-text>{{ $a['text'] }}</a>
    @else
        <p class="site-announce-popup__text" data-site-announce-text>{{ $a['text'] }}</p>
    @endif
    @if ($a['countdown'])
        <p class="site-announce-popup__countdown" data-site-announce-countdown>{{ $a['countdown'] }}</p>
    @endif
    @if ($a['buttons'] !== [])
        <div class="site-announce-popup__actions">
            @include('announcements::buttons', ['a' => $a, 'class' => 'site-announce-popup__button'])
        </div>
    @endif
</x-modal>
