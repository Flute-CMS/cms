{{-- Who the record is about, always in sight: $panel from PlayerPanel::of(); $large = the panel is about the player alone. --}}
@php
    $hours = intdiv($panel['played'], 3600);
    $online = $panel['server'] !== null;
    $key = array_filter([
        $online ? __('staff.player.now_on', ['server' => $panel['server']]) : __('staff.player.offline'),
        $panel['played'] <= 0 ? null : __('staff.player.played_for', [
            'time' => $hours > 0 ? __('staff.age.hours', ['h' => $hours]) : \Flute\Core\Moderation\PlayerPanel::duration($panel['played']),
        ]),
    ]);
@endphp
<div @class(['staff-strip', 'staff-strip--large' => $large])>
    <x-avatar :size="$large ? 'lg' : null" :src="$faces[$panel['player']->id]['src'] ?? $panel['account']?->getAvatarUrl()" alt=""
        :fallback="mb_strtoupper(mb_substr($panel['name'], 0, 1))" />
    <div class="staff-strip__who">
        <div class="staff-item__title-row">
            @if ($large)
                <h2 class="staff-item__title">{{ $panel['name'] }}</h2>
            @else
                <h3 class="staff-strip__name">
                    <a href="{{ $to(['player' => $panel['player']->id]) }}" hx-boost="true" hx-target="#staff" hx-select="#staff" hx-swap="morph:outerHTML">{{ $panel['name'] }}</a>
                </h3>
            @endif
            @foreach ($panel['badges'] as $badge)
                <x-chip :type="$badge->tone === 'neutral' ? 'default' : $badge->tone" :variant="$badge->tone === 'neutral' ? 'secondary' : 'soft'" size="sm">{{ __($badge->label) }}</x-chip>
            @endforeach
        </div>
        <p class="staff__meta staff-strip__key">
            @if ($online)<span class="staff-strip__live" aria-hidden="true"></span>@endif{{ implode(' · ', $key) }}
        </p>
    </div>
    @if ($records !== [])
        <a class="staff__quiet staff-strip__records" href="#staff-open-records" data-staff-goto="staff-open-records">{{ __(!$large && $queue !== null ? 'staff.player.more_records' : 'staff.player.open_records', ['count' => count($records)]) }}</a>
    @endif
</div>
