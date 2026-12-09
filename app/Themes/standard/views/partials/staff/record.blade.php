{{-- Body of a record: its details as a compact grid, then what the decision rests on. $item, $facts, $evidence. --}}
<div class="staff-record">
    @if ($facts !== [] || $item->url)
        <section class="staff-item__section">
            @if ($facts !== [])
                <dl class="staff-facts">
                    @foreach ($facts as $fact)
                        @php
                            $isLink = preg_match('~^https?://\S+$~i', (string) $fact['value']) === 1;
                        @endphp
                        <div @class(['staff-facts__cell', 'staff-facts__cell--wide' => $isLink || mb_strlen((string) $fact['value']) > 32])>
                            <dt class="staff-facts__label">{{ $fact['label'] ?? '' }}</dt>
                            @if ($isLink)
                                <dd class="staff-facts__value staff-facts__value--link"><a href="{{ $fact['value'] }}" target="_blank" rel="noopener noreferrer nofollow" title="{{ $fact['value'] }}">{{ preg_replace('~^https?://(www\.)?~i', '', (string) $fact['value']) }}</a></dd>
                            @else
                                <dd class="staff-facts__value">{{ $fact['value'] }}</dd>
                            @endif
                        </div>
                    @endforeach
                </dl>
            @endif
            @if ($item->url)
                <x-link :swap="true" class="staff-item__open" href="{{ url($item->url) }}">@t('staff.item.open')</x-link>
            @endif
        </section>
    @endif

    @php
        $bodyHtml = $item->markdown && trim((string) $item->body) !== '' ? markdown()->parseMarkdown($item->body, remoteImages: false) : null;
        $hasBody = $bodyHtml !== null ? trim(strip_tags($bodyHtml, '<img>')) !== '' : trim((string) $item->body) !== '';
    @endphp
    @if ($hasBody)
        @php
            $lines = preg_split('/\R/u', trim($item->body)) ?: [];
            $long = !$item->markdown && count($lines) > 4;
        @endphp
        <section class="staff-item__section">
            <h3 class="staff__subheading">@t('staff.item.body')</h3>
            @if ($item->markdown)
                <x-typography-prose class="staff-item__body">{!! $bodyHtml !!}</x-typography-prose>
            @elseif ($long)
                <div class="staff-item__fold">
                    <x-disclosure :label="$lines[0] . ' · ' . __('staff.item.more')">
                        <p class="staff-item__body">{{ implode("\n", array_slice($lines, 1)) }}</p>
                    </x-disclosure>
                </div>
            @else
                <p class="staff-item__body">{{ $item->body }}</p>
            @endif
        </section>
    @endif

    @if ($evidence !== [])
        <section class="staff-item__section">
            <h3 class="staff__subheading">@t('staff.item.evidence')</h3>
            @include('flute::partials.staff.evidence')
        </section>
    @endif
</div>
