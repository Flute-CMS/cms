@php
    /**
     * @var array{external_id: string, name: string, ip: string, port: int, suspended: bool, game?: string} $server
     * @var ?string $input  'checkbox' | 'radio' | null (read-only row)
     * @var ?string $name   input name
     * @var bool $checked
     * @var bool $disabled
     * @var ?string $note   one plain sentence under the name (what happens to it)
     */
    $games = \Flute\Admin\Packages\Server\Support\ServerGames::options();
    $game = (string) ($server['game'] ?? '');
    $gameName = $game !== '' ? ($games[$game] ?? $game) : null;
    $gameName = is_array($gameName) ? ($gameName['text'] ?? $game) : $gameName;
    $steamArt = ctype_digit($game)
        ? 'https://cdn.cloudflare.steamstatic.com/steam/apps/' . $game . '/capsule_sm_120.jpg'
        : null;
    $input = $input ?? null;
    $tag = $input !== null ? 'label' : 'div';
@endphp
<{{ $tag }} @class(['flute-import-row', 'flute-import-row--suspended' => $server['suspended'], 'flute-import-row--static' => $input === null])>
    @if($input !== null)
        <input type="{{ $input }}" name="{{ $name }}" value="{{ $server['external_id'] }}"
            @if($input === 'checkbox') data-flute-select @endif
            @checked($checked ?? false) @disabled($disabled ?? false)>
    @endif
    <span class="flute-import-row__art">
        @if($steamArt)
            <img src="{{ $steamArt }}" alt="" loading="lazy" data-img-error="remove">
        @else
            <x-icon path="sl.linear.gamepad" />
        @endif
    </span>
    <span class="flute-import-row__main">
        <span class="flute-import-row__name">{{ $server['name'] }}</span>
        <span class="flute-import-row__sub">
            @if(!empty($note))
                <span class="flute-import-row__note">{{ $note }}</span>
            @elseif($gameName !== null)
                <span class="flute-badge flute-badge--muted">{{ $gameName }}</span>
            @else
                <span class="flute-badge flute-badge--muted flute-import-row__unknown">{{ __('admin-server.import.game_unknown') }}</span>
            @endif
            @if($server['suspended'])
                <span class="flute-surface-badge flute-surface-badge--warning">{{ __('admin-server.import.suspended') }}</span>
            @endif
        </span>
    </span>
    <span class="flute-import-row__addr">{{ $server['ip'] }}:{{ $server['port'] }}</span>
</{{ $tag }}>
