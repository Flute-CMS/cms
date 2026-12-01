@php
    $row = $row ?? [];
    $fmt = static fn($d) => $d ? $d->format('d.m H:i') : null;
    $from = $fmt($row['startsAt'] ?? null);
    $to = $fmt($row['endsAt'] ?? null);
    $line = match (true) {
        $from && $to => __('admin-announcements.when.range', [':from' => $from, ':to' => $to]),
        (bool) $from => __('admin-announcements.when.from', [':date' => $from]),
        (bool) $to => __('admin-announcements.when.until', [':date' => $to]),
        default => __('admin-announcements.when.always'),
    };
    $countdown = $fmt($row['countdownAt'] ?? null);
@endphp
<div class="flute-titledesc">
    <span class="flute-titledesc__title ann-when">{{ $line }}</span>
    @if ($countdown)
        <span class="flute-titledesc__desc text-muted">{{ __('admin-announcements.when.countdown', [':date' => $countdown]) }}</span>
    @endif
</div>
