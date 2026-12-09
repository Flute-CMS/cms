@php
    /** @var string $mod the server's game; a caller may pass other $builds of the catalog */
    $builds ??= \Flute\Admin\Packages\Server\Support\LinkPluginCatalog::builds($mod);
    // Builds without a direct file all fall back to one releases page: one button for them, platforms listed as text.
    $rows = [];
    foreach ($builds as $build) {
        $rows[$build['url']] ??= $build + ['platforms' => []];
        $rows[$build['url']]['platforms'][] = $build['platform'];
    }
@endphp
@if($rows !== [])
    <div class="flute-link-download">
        @foreach ($rows as $build)
            @php($byPlatform = count($rows) > 1 && count($build['platforms']) === 1)
            <div class="flute-link-download__row">
                <span class="flute-link-download__name">
                    {{ $byPlatform ? $build['platform'] : $build['plugin'] }}
                    <small>{{ $byPlatform ? $build['plugin'] : implode(', ', $build['platforms']) }}@if($build['version']) · {{ $build['version'] }}@endif</small>
                </span>
                <a class="flute-ui-button flute-ui-button--secondary flute-ui-button--small" href="{{ $build['url'] }}"
                    target="_blank" rel="noopener" @if($build['direct']) download @endif>
                    <span>{{ __($build['direct'] ? 'admin-server.plugins.link.download' : 'admin-server.plugins.link.download_page') }}</span>
                </a>
            </div>
        @endforeach
    </div>
@endif
