@if ($variant === 'sidebar')
    @include('flute::partials.sidebar-nav-socials')
@else
    <x-footer.socials />
@endif
