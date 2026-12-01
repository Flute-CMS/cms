<div class="container site-announce-wrap">
    <div @class(['site-announce', 'site-announce--' . $a['style'], 'site-announce--linked' => $a['link']]) role="region" aria-label="{{ __('announcements.region') }}"
        data-site-announce="{{ $a['token'] }}" data-site-announce-type="bar" data-scope="{{ $a['scope'] }}"
        @if ($a['countdownAt']) data-countdown-at="{{ $a['countdownAt'] }}" data-after-text="{{ $a['afterText'] }}" @endif
        @if ($a['endsAt']) data-ends-at="{{ $a['endsAt'] }}" @endif>
        @if ($a['image'])
            <img class="site-announce__image" src="{{ $a['image'] }}" alt="" width="32" height="32" loading="lazy">
        @elseif ($a['icon'])
            <x-icon :path="$a['icon']" class="site-announce__icon" />
        @endif
        @php($tag = $a['link'] ? 'a' : 'p')
        <{{ $tag }} class="site-announce__body" @if ($a['link']) href="{{ $a['link'] }}" @endif>
            @if ($a['title'] !== '')
                <strong class="site-announce__title">{{ $a['title'] }}</strong>
            @endif
            <span class="site-announce__text" data-site-announce-text>{{ $a['text'] }}</span>
            @if ($a['countdown'])
                <span class="site-announce__countdown" data-site-announce-countdown>{{ $a['countdown'] }}</span>
            @endif
        </{{ $tag }}>
        @if ($a['buttons'] !== [])
            <div class="site-announce__actions">
                @include('announcements::buttons', ['a' => $a])
            </div>
        @endif
        @if ($a['dismissible'])
            <button type="button" class="site-announce__close" data-site-announce-dismiss
                aria-label="{{ __('announcements.dismiss') }}">
                <x-icon path="tb.outline.x" />
            </button>
        @endif
    </div>
</div>
@if ($a['dismissible'] && empty($preview))
    {{-- Page-cached HTML cannot know the cookie: drop a dismissed bar before first paint. --}}
    <script @nonce>(function(e){var m=document.cookie.match(/(?:^|; )flute_announce=([^;]*)/);if(m&&('.'+decodeURIComponent(m[1])+'.').indexOf('.'+e.firstElementChild.dataset.siteAnnounce+'.')>-1)e.remove()})(document.currentScript.previousElementSibling)</script>
@endif
