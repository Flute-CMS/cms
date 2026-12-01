<div class="ann-preview__dialog site-announce-popup site-announce-popup--{{ $a['style'] }}">
    @if ($a['title'] !== '')
        <p class="ann-preview__dialog-title">{{ $a['title'] }}</p>
    @endif
    @if ($a['image'])
        <img class="site-announce-popup__image" src="{{ $a['image'] }}" alt="">
    @elseif ($a['icon'])
        <x-icon :path="$a['icon']" class="site-announce-popup__icon" />
    @endif
    <p class="site-announce-popup__text">{{ $a['text'] }}</p>
    @if ($a['countdown'])
        <p class="site-announce-popup__countdown">{{ $a['countdown'] }}</p>
    @endif
    @if ($a['buttons'] !== [])
        <div class="site-announce-popup__actions">
            @foreach ($a['buttons'] as $button)
                <span
                    class="site-announce__button site-announce__button--{{ $button['style'] }} site-announce-popup__button">
                    @if ($button['icon'])
                        <x-icon :path="$button['icon']" />
                    @endif
                    <span>{{ $button['label'] }}</span>
                </span>
            @endforeach
        </div>
    @endif
</div>
