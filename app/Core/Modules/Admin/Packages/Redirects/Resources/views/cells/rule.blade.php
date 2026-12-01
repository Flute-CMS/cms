@php
    $row = $row ?? [];
    $from = (string) ($row['fromUrl'] ?? '');
    $to = (string) ($row['toUrl'] ?? '');
    $external = str_starts_with($to, 'http://') || str_starts_with($to, 'https://');
@endphp
<div class="redirect-rule">
    <span class="redirect-rule__from flute-copyable" data-flute-copy="{{ $from }}">{{ $from }}</span>
    <span class="redirect-rule__arrow" aria-hidden="true"><x-icon path="sl.linear.arrow-right" /></span>
    <span class="redirect-rule__to">
        @if($external)<x-icon path="sl.linear.square-top-down" class="redirect-rule__ext" />@endif
        {{ $to }}
    </span>
    <span class="flute-badge flute-badge--muted">{{ __('admin-redirects.fields.status_code.' . ((int) ($row['statusCode'] ?? 302) === 301 ? 'permanent' : 'temporary')) }}</span>
</div>
