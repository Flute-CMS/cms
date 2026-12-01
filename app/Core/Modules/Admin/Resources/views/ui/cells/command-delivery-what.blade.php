@php
    $row = $row ?? [];
    $player = (string) ($row['player'] ?? '');
    // A raw UUID renders as "player without a site account", which already says "player".
    $anonymous = empty($row['player_url']) && preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i', $player) === 1;
@endphp
<div class="flute-titledesc">
    <span class="flute-titledesc__title">{{ $value }}</span>
    @if(!empty($withPlayer) && $player !== '')
        <span class="flute-titledesc__desc">
            @unless($anonymous){{ __('admin-server.connect.columns.player') }}:@endunless
            @include('admin::ui.cells.command-delivery-player', ['value' => $player, 'row' => $row])
        </span>
    @endif
    <span class="flute-titledesc__desc text-muted">{{ $row['note'] ?? '' }}</span>
</div>
