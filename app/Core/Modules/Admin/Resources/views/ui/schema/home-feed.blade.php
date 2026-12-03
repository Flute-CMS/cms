@php
    /**
     * Activity feed: one line per event, grouped by day from each row's `ts`.
     *
     * @var \Flute\Admin\UI\Schema\Component $component
     */
    $id = $component->getId();
    $rows = $component->getChildren();
    $moreHref = (string) $component->getProp('moreHref', '');

    $dayLabel = static function (int $ts): string {
        if ($ts <= 0) {
            return '';
        }
        $day = \Carbon\Carbon::createFromTimestamp($ts, date_default_timezone_get())->locale(app()->getLang());
        if ($day->isToday()) {
            return __('admin-home.feed.today');
        }
        if ($day->isYesterday()) {
            return __('admin-home.feed.yesterday');
        }

        return mb_ucfirst($day->translatedFormat('j F'));
    };
    $lastDay = null;
@endphp
<div class="flute-feed" @if($id) data-flute-component="{{ $id }}" @endif>
    @foreach($rows as $row)
        @php
            $icon   = (string) $row->getProp('icon', 'sl.linear.record-circle');
            $avatar = $row->getProp('avatar');
            $avatar = is_string($avatar) && $avatar !== '' ? $avatar : null;
            $actor  = (string) $row->getProp('actor', '');
            $text   = (string) $row->getProp('text', '');
            $time   = (string) $row->getProp('time', '');
            $href   = (string) $row->getProp('href', '');
            $empty  = (bool) $row->getProp('empty', false);
            $day    = $dayLabel((int) $row->getProp('ts', 0));
            $tag    = !$empty && $href !== '' ? 'a' : 'div';
        @endphp
        @if($empty)
            <div class="flute-feed__empty" @if($row->getId()) data-flute-component="{{ $row->getId() }}" @endif>{{ __($text) }}</div>
            @continue
        @endif
        @if($day !== '' && $day !== $lastDay)
            @php $lastDay = $day; @endphp
            <div class="flute-feed__day">{{ $day }}</div>
        @endif
        <{{ $tag }}
            class="flute-feed__row"
            @if($tag === 'a') href="{{ $href }}" @endif
            @if($row->getId()) data-flute-component="{{ $row->getId() }}" @endif
        >
            @if($avatar)
                <img class="flute-feed__avatar" src="{{ $avatar }}" alt="" width="20" height="20" loading="lazy" decoding="async" />
            @else
                <span class="flute-feed__ic" aria-hidden="true"><x-icon :path="$icon" /></span>
            @endif
            <span class="flute-feed__text">@if($actor !== '')<b>{{ $actor }}</b> @endif{{ __($text) }}</span>
            @if($time !== '')<time class="flute-feed__time">{{ $time }}</time>@endif
        </{{ $tag }}>
    @endforeach
    @if($moreHref !== '')
        <a class="flute-feed__all" href="{{ $moreHref }}">{{ __('admin-home.feed.all') }}</a>
    @endif
</div>
