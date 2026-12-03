@switch($variant)
    @case('strip')
        <x-header.mobile-logo />
    @break

    @case('sidebar')
        @include('flute::partials.sidebar-nav-logo')
    @break

    @case('footer')
        <x-footer.logo />
    @break

    @default
        <x-header.logo :show-text="true" />
@endswitch
