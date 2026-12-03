@if (theme_scheme() !== null)
@elseif ($variant === 'segmented')
    @include('flute::partials.sidebar-nav-theme')
@else
    <x-header.theme-switcher :placement="$settings['placement'] ?? 'bottom-start'" />
@endif
