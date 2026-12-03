{{-- Balance top-up trigger: the lk-modal when the site uses one, else the /lk page. --}}
@if (config('lk.only_modal'))
    <button type="button" {{ $attributes->merge(['data-modal-open' => 'lk-modal']) }}>{{ $slot }}</button>
@else
    <a href="{{ url('/lk') }}" hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true" {{ $attributes }}>{{ $slot }}</a>
@endif
