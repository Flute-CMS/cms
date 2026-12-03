{{-- Side layout: the bar's left zone. Refreshed out of band from #main through the shell.crumbs block (partials/breadcrumb). --}}
@php
    $_crumbs = breadcrumb()->all();
    // "Up", not history.back(): the parent crumb when there is one, otherwise home.
    $_isHome = trim(request()->getPathInfo(), '/') === '';
    $_upUrl = count($_crumbs) > 1 ? ($_crumbs[count($_crumbs) - 2]['url'] ?: url('/')) : url('/');
    $_pageTitle = '';
    if (!$_crumbs) {
        $_pageTitle = !empty(page()->title)
            ? transValue(page()->title)
            : (\Illuminate\Support\Facades\View::hasSection('title') ? trim(\Illuminate\Support\Facades\View::yieldContent('title')) : '');
    }
@endphp
<nav class="breadcrumb breadcrumb--navbar" id="navbar-breadcrumb" aria-label="{{ __('def.breadcrumb') }}"
    hx-boost="true" hx-target="#main" hx-swap="outerHTML transition:true">
    @if (!$_isHome)
        <a class="breadcrumb-back" href="{{ $_upUrl }}" aria-label="{{ __('def.back') }}"
            data-tooltip="{{ __('def.back') }}">
            <x-icon path="sl.linear.arrow-left" aria-hidden="true" />
        </a>
    @endif
    @if ($_crumbs)
        <ul class="breadcrumb-links">
            @foreach ($_crumbs as $index => $crumb)
                <li>
                    @if ($index > 0)
                        <div class="breadcrumb-box">
                            <x-icon path="sl.linear.alt-arrow-right" class="breadcrumb-icon" aria-hidden="true" />
                            @if ($crumb['url'] && $index < count($_crumbs) - 1)
                                <a href="{{ $crumb['url'] }}" class="breadcrumb-text">{{ $crumb['title'] }}</a>
                            @else
                                <span class="breadcrumb-text" aria-current="page">{{ $crumb['title'] }}</span>
                            @endif
                        </div>
                    @else
                        <a href="{{ $crumb['url'] ?: '#' }}" class="breadcrumb-box">
                            <span class="breadcrumb-text">{{ $crumb['title'] }}</span>
                        </a>
                    @endif
                </li>
            @endforeach
        </ul>
    @elseif ($_pageTitle !== '')
        <span class="breadcrumb-title" aria-current="page">{{ $_pageTitle }}</span>
    @endif
</nav>
