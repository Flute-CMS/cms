@php
    /** @var \Flute\Core\Database\Entities\Server[] $servers */
@endphp
<div class="flute-scan-step">
    <div class="flute-scan-step__grid">
        @foreach($servers as $server)
            <div class="flute-ui-card flute-scan-step__card">
                <div class="flute-ui-card__header">
                    <h3 class="flute-ui-card__title">
                        <a href="{{ url('/admin/servers/' . $server->id) }}">{{ $server->name }}</a>
                    </h3>
                    <span class="flute-import-row__addr">{{ $server->ip }}:{{ $server->port }}</span>
                </div>
                <div class="flute-ui-card__body">
                    <div data-scan-url="{{ url('/admin/servers/scan?id=' . $server->id) }}">
                        <p class="flute-scan__loading">
                            <x-icon path="sl.linear.refresh" />
                            {{ __('admin-server.scan.scanning') }}
                        </p>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</div>
