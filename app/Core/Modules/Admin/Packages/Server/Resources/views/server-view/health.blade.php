@php
    /**
     * Side column; reads the same facts as the Integrations tab, compressed.
     *
     * @var list<array{label: string, tone: string, text: string, tip?: string, href: ?string}> $rows
     */
@endphp
<section class="flute-ui-card sv-health">
    <div class="flute-ui-card__header">
        <h3 class="flute-ui-card__title">{{ __('admin-server.page.health_title') }}</h3>
    </div>
    <ul class="sv-health__list">
        @foreach($rows as $row)
            @php($tip = ($row['tip'] ?? '') !== '' ? $row['tip'] : (mb_strlen($row['text']) > 20 ? $row['text'] : null))
            <li class="sv-health__row">
                <span class="flute-dot flute-dot--{{ $row['tone'] }}" aria-hidden="true"></span>
                <span class="sv-health__label">{{ $row['label'] }}</span>
                @if($row['href'])
                    <a class="sv-health__text" href="{{ $row['href'] }}" @if($tip) data-tooltip="{{ $tip }}" @endif>{{ $row['text'] }}</a>
                @else
                    <span class="sv-health__text" @if($tip) data-tooltip="{{ $tip }}" @endif>{{ $row['text'] }}</span>
                @endif
            </li>
        @endforeach
    </ul>
</section>
