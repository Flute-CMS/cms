@php
    /** @var array $row */
@endphp
<span class="flute-social-target">
    @if(!empty($row['url']) && \Flute\Core\Support\UrlSupport::isHref((string) $row['url']))
        <a href="{{ $row['url'] }}" target="_blank" rel="noopener">{{ $row['target'] }}</a>
    @else
        <span>{{ $row['target'] }}</span>
    @endif
    @if(!empty($row['hidden']))
        <span class="flute-badge flute-badge--muted">{{ __('admin-users.status.hidden') }}</span>
    @endif
</span>
