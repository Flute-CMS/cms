@php
    $issues = is_array($value ?? null) ? $value : [];
@endphp
@if($issues === [])
    <span class="redirect-status redirect-status--ok">
        <span class="redirect-status__dot" aria-hidden="true"></span>
        {{ __('admin-redirects.status.ok') }}
    </span>
@else
    <div class="redirect-status redirect-status--warn">
        @foreach($issues as $issue)
            <span class="flute-badge flute-badge--warning">{{ __('admin-redirects.status.' . $issue) }}</span>
        @endforeach
    </div>
@endif
