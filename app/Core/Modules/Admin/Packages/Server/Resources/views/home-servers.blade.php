@php
    /**
     * Carries its own heading: the home.servers slot is title-less.
     *
     * @var array<int, array{name:string,game:string,endpoint:string,enabled:bool,online:bool,map:string,players:int,maxPlayers:int,url:string}> $rows
     * @var int $onlineCount
     * @var int $total
     * @var int $players
     * @var string $allUrl
     */
@endphp
<div class="flute-hsrv">
    <div class="flute-hsrv__head">
        <h2 class="flute-hsrv__title">{{ __('admin-home.servers.title') }}</h2>
        <a class="flute-hsrv__all" href="{{ $allUrl }}">{{ __('admin-home.servers.all') }}</a>
    </div>
    <div class="flute-hsrv__list">
        <div class="flute-hsrv__summary">
            {{ __('admin-home.servers.summary', ['online' => $onlineCount, 'total' => $total, 'players' => $players]) }}
        </div>
        @foreach ($rows as $row)
            <a class="flute-hsrv__row" href="{{ $row['url'] }}">
                <span class="flute-hsrv__dot @if(!$row['enabled']) flute-hsrv__dot--off @elseif($row['online']) flute-hsrv__dot--on @endif"></span>
                <span class="flute-hsrv__name">{{ $row['name'] }}</span>
                <span class="flute-hsrv__meta">{{ $row['game'] }}@if($row['map'] !== '') &middot; {{ $row['map'] }}@endif</span>
                <span class="flute-hsrv__players @if($row['enabled'] && !$row['online']) flute-hsrv__players--off @endif">
                    @if(!$row['enabled'])
                        {{ __('admin-server.status.inactive') }}
                    @elseif($row['online'])
                        {{ $row['players'] }}@if($row['maxPlayers'] > 0)/{{ $row['maxPlayers'] }}@endif
                    @else
                        {{ __('admin-home.servers.offline') }}
                    @endif
                </span>
            </a>
        @endforeach
    </div>
</div>
