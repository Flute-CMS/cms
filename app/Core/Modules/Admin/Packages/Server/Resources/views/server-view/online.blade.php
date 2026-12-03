@php
    /**
     * Re-fetched every 15 s by server-view.js; the root keeps its data-flute-component id.
     * Player actions exist only for what the GameLink plugin reports it can do.
     *
     * @var int $serverId
     * @var bool $online
     * @var list<array{name: string, href: ?string, meta: string, groups: list<string>, identity: ?string}> $rows
     * @var int $max
     * @var list<string> $actions supported player actions (kick, message, ban)
     * @var string $source link|query
     */
    $count = count($rows);
@endphp
<section class="flute-ui-card sv-online" data-flute-component="sv-online" aria-live="polite">
    <div class="flute-ui-card__header">
        <h3 class="flute-ui-card__title">{{ __('admin-server.page.online_title') }}</h3>
        @if($online)
            <span class="sv-online__count">{{ $count }}@if($max > 0)<span> / {{ $max }}</span>@endif</span>
        @endif
    </div>

    @if(!$online)
        <p class="sv-online__empty">{{ __('admin-server.page.online_offline') }}</p>
    @elseif($count === 0)
        <p class="sv-online__empty">{{ __('admin-server.page.online_empty') }}</p>
    @else
        <ul class="sv-online__list">
            @foreach($rows as $row)
                <li class="sv-online__row">
                    <span class="sv-online__avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($row['name'] !== '' ? $row['name'] : '?', 0, 1)) }}</span>
                    <span class="sv-online__who">
                        @if($row['href'])
                            <a class="sv-online__name" href="{{ $row['href'] }}">{{ $row['name'] }}</a>
                        @else
                            <span class="sv-online__name">{{ $row['name'] !== '' ? $row['name'] : __('admin-server.page.unnamed') }}</span>
                        @endif
                        @if($row['meta'] !== '' || $row['groups'] !== [])
                            <span class="sv-online__meta">
                                @foreach($row['groups'] as $group)<span class="sv-online__group">{{ $group }}</span>@endforeach
                                {{ $row['meta'] }}
                            </span>
                        @endif
                    </span>
                    @if($row['identity'] !== null && $actions !== [])
                        <button type="button" class="flute-ui-button flute-ui-button--ghost flute-ui-button--small sv-online__act"
                            data-flute-surface-open="server.player" data-row-id="{{ $serverId }}"
                            data-surface-params='{{ json_encode(['type' => 'modal', 'identity' => $row['identity'], 'name' => $row['name']], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) }}'
                            aria-label="{{ __('admin-server.page.player_actions', ['%name%' => $row['name']]) }}">
                            <x-icon path="sl.linear.menu-dots" />
                        </button>
                    @endif
                </li>
            @endforeach
        </ul>
        @if($source === 'query' && $actions === [])
            <p class="sv-online__foot">{{ __('admin-server.page.online_query_hint') }}</p>
        @endif
    @endif
</section>
