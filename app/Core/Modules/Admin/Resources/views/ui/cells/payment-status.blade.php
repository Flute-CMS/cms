@php
    $status = (string) ($row['status'] ?? (!empty($value) ? 'paid' : 'unpaid'));
    $icon = match ($status) {
        'paid' => 'sl.linear.check-circle',
        'unpaid', 'review', 'expired' => 'sl.linear.clock-circle',
        'rejected' => 'sl.linear.close-circle',
        default => 'sl.linear.undo-left',
    };
@endphp
<span class="flute-badge flute-badge--{{ \Flute\Admin\Packages\Payment\Support\InvoiceStatus::tone($status) }}">
    <x-icon :path="$icon" />
    {{ __('admin-payment.status.' . $status) }}
</span>
