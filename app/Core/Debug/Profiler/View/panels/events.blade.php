@php
    /** @var array<string,mixed> $data */
    $events = $data['events'] ?? [];
    $eventCount = (int) ($data['event_count'] ?? 0);
    $listenerCount = (int) ($data['listener_count'] ?? 0);
    $available = (bool) ($data['available'] ?? false);
    $traced = (bool) ($data['traced'] ?? false);
@endphp
<h2>Events / Listeners</h2>

<div class="metrics">
    <div class="metric-group">
        <div class="metric">
            <span class="value">{{ $eventCount }}</span>
            <span class="label">Events</span>
        </div>
        <div class="metric">
            <span class="value">{{ $listenerCount }}</span>
            <span class="label">Listeners</span>
        </div>
        <div class="metric">
            <span class="value value--text">{{ $traced ? 'On' : 'Off' }}</span>
            <span class="label">Request tracing</span>
        </div>
    </div>
</div>

@unless($traced)
    <div class="callout status-warning">
        <strong>Registered listeners only.</strong> This stack dispatches through a plain
        dispatcher (no traceable wrapper), so per-request <em>dispatched</em> events and
        <em>called&nbsp;/&nbsp;not-called</em> status aren't recorded. The list below is every
        listener currently registered, in priority order &mdash; Symfony's
        &ldquo;Not called listeners&rdquo; equivalent.
    </div>
@endunless

@if(!$available)
    <div class="empty"><p>Event dispatcher unavailable this request.</p></div>
@elseif(empty($events))
    <div class="empty"><p>No listeners registered.</p></div>
@else
    @foreach($events as $ev)
        <h3>
            <span title="{{ $ev['name'] ?? '' }}">{{ \Flute\Core\Debug\DebugFormat::shortClass((string) ($ev['name'] ?? '')) }}</span>
            <span class="badge">{{ (int) ($ev['count'] ?? 0) }}</span>
        </h3>
        <table>
            <thead>
                <tr><th style="width:90px;">Priority</th><th>Listener</th></tr>
            </thead>
            <tbody>
            @foreach(($ev['listeners'] ?? []) as $l)
                <tr>
                    <td><span class="font-normal">{{ (int) ($l['priority'] ?? 0) }}</span></td>
                    <td><span title="{{ $l['label'] ?? '' }}">{{ \Flute\Core\Debug\DebugFormat::shortClass((string) ($l['label'] ?? '')) }}</span></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endforeach
@endif
