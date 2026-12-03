@php
    /** @var string $mod the server's game; a caller may pass other $builds of the catalog */
    $builds ??= \Flute\Admin\Packages\Server\Support\LinkPluginCatalog::builds($mod);
@endphp
@if($builds !== [])
    <div class="flute-link-download">
        @foreach ($builds as $build)
            <div class="flute-link-download__row">
                <span class="flute-link-download__name">
                    @if(count($builds) > 1){{ $build['platform'] }}@else{{ $build['plugin'] }}@endif
                    <small>{{ count($builds) > 1 ? $build['plugin'] : $build['platform'] }}@if($build['version']) · {{ $build['version'] }}@endif</small>
                </span>
                <a class="flute-ui-button flute-ui-button--secondary flute-ui-button--small" href="{{ $build['url'] }}"
                    target="_blank" rel="noopener" @if($build['direct']) download @endif>
                    <span>{{ __($build['direct'] ? 'admin-server.plugins.link.download' : 'admin-server.plugins.link.download_page') }}</span>
                </a>
            </div>
        @endforeach
    </div>
@endif
