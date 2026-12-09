@php
    $failures = (int) ($row['failureCount'] ?? 0);
    [$tone, $label] = match (true) {
        empty($value) => ['muted', 'paused'],
        $failures > 0 => ['warning', 'failing'],
        default => ['success', 'active'],
    };
@endphp
<span class="flute-badge flute-badge--{{ $tone }}" @if($label === 'failing') data-tooltip="{{ trans_choice('admin-api-integrations.webhooks.status.failing_hint', $failures) }}" @endif>{{ __('admin-api-integrations.webhooks.status.' . $label) }}</span>
