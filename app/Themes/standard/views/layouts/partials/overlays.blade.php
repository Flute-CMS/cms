@includeIf('flute::partials.confirmation')

@if (!$isPartialRequest && user()->isLoggedIn())
    @include('ui::partials.elevation', ['endpoint' => url('/reauth'), 'dialog' => true])
@endif

@if (!$isPartialRequest)
    @include('ui::partials.action-modal')
@endif

@if (!$isPartialRequest)
    <div id="alerts-container">
        @stack('toast-container')

        @if (isset($sections['toast-container']))
            {!! $sections['toast-container'] !!}
        @endif
    </div>

    @includeIf('flute::components.right-sidebar')
    @includeIf('flute::components.tab-bar')

    <div id="modals">
        @include('flute::partials.default-modals')
        @include('flute::partials.image-cropper')

        @stack('modals')

        @if (isset($sections['modals']))
            {!! $sections['modals'] !!}
        @endif
    </div>

    @includeIf('flute::components.user-card')

    @include('flute::components.richtext-icons')
@endif
