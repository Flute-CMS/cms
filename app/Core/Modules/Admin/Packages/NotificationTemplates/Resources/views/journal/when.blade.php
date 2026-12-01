@php($row = $row ?? [])
<div class="flute-titledesc">
    <span class="flute-titledesc__title">{{ carbon($row['scheduledAt'])->format('d.m.Y H:i') }}</span>
    <span class="flute-titledesc__desc text-muted">
        @if ($row['finishedAt'])
            {{ __('admin-notifications.journal.finished', ['at' => carbon($row['finishedAt'])->format('d.m H:i')]) }}
        @elseif ($row['author'])
            {{ __('admin-notifications.journal.author', ['name' => $row['author']]) }}
        @endif
    </span>
</div>
