@php
    /**
     * Recent admin activity on this server, newest first (audit log rows).
     *
     * @var list<array{label: string, tone: string, actor: string, when: string, at: string, detail: string}> $items
     * @var string|null $journalUrl
     */
@endphp
<section class="flute-ui-card sv-activity">
    <div class="flute-ui-card__header">
        <h3 class="flute-ui-card__title">{{ __('admin-server.page.activity_title') }}</h3>
        @if($journalUrl && $items !== [])
            <a class="sv-activity__all" href="{{ $journalUrl }}">{{ __('admin-server.page.activity_all') }}</a>
        @endif
    </div>
    @if($items === [])
        <p class="sv-online__empty">{{ __('admin-server.page.activity_empty') }}</p>
    @else
        <ol class="sv-activity__list">
            @foreach($items as $item)
                <li class="sv-activity__row">
                    <span class="flute-dot flute-dot--{{ $item['tone'] }}" aria-hidden="true"></span>
                    <span class="sv-activity__text">
                        <span class="sv-activity__label">{{ $item['label'] }}</span>
                        @if($item['detail'] !== '')<code class="sv-activity__detail">{{ $item['detail'] }}</code>@endif
                        <span class="sv-activity__by">{{ $item['actor'] }}</span>
                    </span>
                    <time class="sv-activity__when" datetime="{{ $item['at'] }}" title="{{ $item['at'] }}">{{ $item['when'] }}</time>
                </li>
            @endforeach
        </ol>
    @endif
</section>
