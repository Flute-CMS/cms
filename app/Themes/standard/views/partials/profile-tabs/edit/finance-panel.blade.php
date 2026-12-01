@if ($panel === 'payments')
    @include('flute::partials.profile-tabs.edit.payments-native')

    @stack('profile-purchases')
@else
    @include('flute::partials.profile-tabs.edit.balance-history-native')
@endif
