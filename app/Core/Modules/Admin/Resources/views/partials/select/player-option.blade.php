@php
    /** @var \Flute\Core\Database\Entities\Player $item */
    /** @var string $text */
    /** @var mixed $value */
    use Flute\Core\Database\Entities\PlayerIdentity;
    use Flute\Core\Players\PlayerService;

    // Face, account and activity tell two same-named players apart.
    $user = PlayerService::linkedUser($item);
    $identities = $item->identities !== [] ? $item->identities : PlayerIdentity::findAll(['player_id' => $item->id]);
    $tz = new \DateTimeZone((string) config('app.timezone', 'UTC'));
    $seen = $item->lastSeenAt?->setTimezone($tz)->format('d.m.Y');
    $label = $text ?: ( '#' . $value );

    $parts = ['#' . $value];
    if (count($identities) > 0) {
        $parts[] = __('admin-players.identities') . ': ' . count($identities);
    }
    if ($user !== null) {
        $parts[] = __('admin-players.balance') . ' ' . number_format($user->balance, 2, '.', ' ');
    }
    if ($seen !== null) {
        $parts[] = __('admin-players.last_seen') . ' ' . $seen;
    }
@endphp
<div
    class="ts-opt--rich player-opt"
    data-player-id="{{ $value }}"
    data-player-name="{{ $label }}"
    data-player-avatar="{{ $user?->avatar ? url((string) $user->avatar) : '' }}"
    data-player-identities="{{ count($identities) }}"
    data-player-account="{{ $user !== null ? '1' : '' }}"
    data-player-balance="{{ $user !== null ? number_format($user->balance, 2, '.', ' ') : '' }}"
    data-player-seen="{{ $seen ?? '' }}"
>
    @if($user?->avatar)
        <img class="ts-opt__avatar" src="{{ url((string) $user->avatar) }}" alt="" loading="lazy" />
    @else
        <div class="ts-opt__avatar ts-opt__avatar--placeholder">{{ mb_substr((string) $label, 0, 1) }}</div>
    @endif
    <div class="ts-opt__content">
        <span class="ts-opt__label">{{ $label }}</span>
        <span class="ts-opt__desc">{{ implode(' · ', $parts) }}</span>
    </div>
</div>
