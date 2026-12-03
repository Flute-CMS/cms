@php
    /** @var array<string, mixed> $row */
    $state = (string) ($row['state'] ?? 'available');
@endphp
@if($state !== 'available')
    <span class="mp-state mp-state--{{ $state }}">{{ __('admin-marketplace.state.' . $state) }}</span>
@endif
