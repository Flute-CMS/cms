@php
    /**
     * data-wire-surface/fragment for setPage reload; the initial HTML is the server's (viewData()).
     */
    $bhSurface = new \Flute\Core\Modules\Profile\Wire\BalanceHistorySurface();
    $bhContext = \Flute\Core\Wire\WireContext::fromRequest();
    $bhData = $bhSurface->viewData($bhContext);
@endphp

<div yoyo:ignore data-wire-surface="{{ $bhSurface->id() }}" data-wire-fragment="{{ $bhSurface->fragmentId() }}">
    @include('flute::components.profile-tabs.edit.balance-history.index', array_merge($bhData, ['native' => true]))
</div>
