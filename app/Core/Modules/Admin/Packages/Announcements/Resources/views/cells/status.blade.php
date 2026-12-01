@php
    $state = (string) ($value ?? 'draft');
    $tone = ['live' => 'success', 'scheduled' => 'primary', 'draft' => 'muted', 'ended' => 'muted'][$state] ?? 'muted';
@endphp
<span class="flute-badge flute-badge--{{ $tone }}">{{ __('admin-announcements.state.' . $state) }}</span>
