@php
    /**
     * data-wire-surface/fragment for setPage reload; initial HTML is the server's (PaymentsSurface::viewData()).
     */
    $pmtSurface = new \Flute\Core\Modules\Profile\Wire\PaymentsSurface();
    $pmtContext = \Flute\Core\Wire\WireContext::fromRequest();
    $pmtData = $pmtSurface->viewData($pmtContext);
@endphp

<div yoyo:ignore data-wire-surface="{{ $pmtSurface->id() }}" data-wire-fragment="{{ $pmtSurface->fragmentId() }}">
    @include('flute::components.profile-tabs.edit.payments.index', array_merge($pmtData, ['native' => true]))
</div>
