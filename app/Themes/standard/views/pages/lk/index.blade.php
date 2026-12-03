@extends('flute::layouts.app')

@section('robots', 'noindex, follow')

@section('title')
    {{ !empty(page()->title) ? transValue(page()->title) : __('lk.title') }}
@endsection

@php
    $lkPaymentForm = app(\Flute\Core\Modules\Payments\Wire\PaymentFormPresenter::class)->build((bool) $isModal);
@endphp

@push('content')
    <div class="container">
        <article class="lk-content" hx-swap="morph:outerHTML">
            @fragment('lk-card')
                @include($lkPaymentForm['viewName'], $lkPaymentForm)
            @endfragment
        </article>
    </div>
@endpush
