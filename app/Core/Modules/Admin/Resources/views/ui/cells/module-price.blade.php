@php
    $row = $row ?? [];
    $isPaid = !empty($row['isPaid']);
    $price = trim((string) ($value ?? ''));
@endphp
@if($isPaid && $price !== '')
    <span class="flute-badge flute-badge--info">{{ $price }}</span>
@else
    <span class="flute-badge flute-badge--success">{{ __('admin-marketplace.labels.free') }}</span>
@endif
