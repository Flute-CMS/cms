@if ($variant === 'guest')
    @include('flute::partials.payments.guest-topup')
@else
    <x-header.balance />
@endif
