@php
    $row = $row ?? [];
    $tone = ['scheduled' => 'primary', 'sending' => 'warning', 'done' => 'success', 'cancelled' => 'muted'][$row['status']] ?? 'muted';
@endphp
<div class="flute-titledesc">
    <span class="flute-titledesc__title">
        <span class="flute-badge flute-badge--{{ $tone }}">{{ __('admin-notifications.journal.status.' . $row['status']) }}</span>
        {{ __('admin-notifications.journal.progress', ['processed' => $row['processed'], 'total' => $row['total']]) }}
    </span>
    <span class="flute-titledesc__desc text-muted">
        {{ __('admin-notifications.journal.reached', ['reached' => $row['reached']]) }}@if ($row['open'] && $row['rate'] > 0) · {{ __('admin-notifications.journal.rate', ['rate' => $row['rate']]) }}@endif
    </span>
</div>
