@php
    /** @var \Flute\Core\Database\Entities\Server $server */
    /** @var bool $defer lazy (collapsed <details>) vs eager inline scan */
    $defer = $defer ?? true;
@endphp
@if($defer)
    <details class="flute-surface-section" data-scan-lazy>
        <summary>
            <x-icon path="sl.linear.magnifer" />
            {{ __('admin-server.scan.section_title') }}
        </summary>
        <div class="flute-surface-section__body">
            <p class="flute-scan-step__hint">{{ __('admin-server.scan.section_hint') }}</p>
            <div data-scan-url="{{ url('/admin/servers/scan?id=' . $server->id) }}" data-scan-defer>
                <p class="flute-scan__loading">
                    <x-icon path="sl.linear.refresh" />
                    {{ __('admin-server.scan.scanning') }}
                </p>
            </div>
        </div>
    </details>
@else
    <div class="flute-scan-callout">
        <div class="flute-scan-callout__head">
            <div class="flute-scan-callout__text">
                <span class="flute-scan-callout__title">{{ __('admin-server.scan.section_title') }}</span>
                <span class="flute-scan-callout__hint">{{ __('admin-server.scan.section_hint') }}</span>
            </div>
        </div>
        <div data-scan-url="{{ url('/admin/servers/scan?id=' . $server->id) }}">
            <p class="flute-scan__loading">
                <x-icon path="sl.linear.refresh" />
                {{ __('admin-server.scan.scanning') }}
            </p>
        </div>
    </div>
@endif
