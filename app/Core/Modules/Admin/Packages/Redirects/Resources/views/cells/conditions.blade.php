@php
    $row = $row ?? [];
    $items = is_array($row['conditions'] ?? null) ? $row['conditions'] : [];
    $groups = (int) ($row['groupCount'] ?? 0);
    $shown = array_slice($items, 0, 2);
    $rest = count($items) - count($shown);
@endphp
@if($items === [])
    <span class="redirect-conditions__always">{{ __('admin-redirects.conditions.always') }}</span>
@else
    <div class="redirect-conditions" title="{{ implode(' · ', $items) }}">
        @foreach($shown as $item)
            <span class="flute-badge">{{ $item }}</span>
        @endforeach
        @if($rest > 0)
            <span class="flute-badge flute-badge--muted">+{{ $rest }}</span>
        @endif
        @if($groups > 1)
            <span class="redirect-conditions__groups">{{ __('admin-redirects.conditions.groups', ['count' => $groups]) }}</span>
        @endif
    </div>
@endif
