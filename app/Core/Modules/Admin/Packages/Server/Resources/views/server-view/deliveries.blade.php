@php
    /** @var string $table */
    /** @var string $all */
@endphp
<div class="sv-link-row">
    <p class="sv-link-row__text">{{ __('admin-server.deliveries.tab_desc') }}</p>
    <a class="flute-ui-button flute-ui-button--secondary flute-ui-button--small" href="{{ $all }}">
        <span>{{ __('admin-server.deliveries.open_all') }}</span>
    </a>
</div>
{!! $table !!}
