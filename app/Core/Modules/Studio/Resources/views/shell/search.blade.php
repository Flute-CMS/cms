@if ($variant === 'sidebar')
    @include('flute::partials.sidebar-nav-search')
@else
    @include('global-search::search-trigger')
@endif
