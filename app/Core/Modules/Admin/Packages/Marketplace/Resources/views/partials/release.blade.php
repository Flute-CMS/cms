@php
    /** @var array<string, mixed> $release */
    $version = (string) ($release['version'] ?? '');
    $changes = trim((string) ($release['changes'] ?? $release['description'] ?? ''));
    $stamp = !empty($release['date']) ? strtotime((string) $release['date']) : false;
@endphp
<li class="mp-release">
    <p class="mp-release__head">
        <span class="mp-release__version">v{{ $version }}</span>
        @if($stamp !== false)
            <time class="mp-release__date" datetime="{{ date('c', $stamp) }}">{{ date(default_date_format(true), $stamp) }}</time>
        @endif
        @if($installed !== '' && $version === $installed)
            <span class="mp-state mp-state--active">{{ __('admin-marketplace.labels.on_site') }}</span>
        @endif
    </p>
    @if($changes !== '')
        <div class="mp-prose">{!! markdown()->parse($changes, remoteImages: false) !!}</div>
    @endif
</li>
