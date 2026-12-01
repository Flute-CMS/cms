@auth
    <x-header.profile />
@else
    @include('flute::components.header.auth-buttons')
@endauth
