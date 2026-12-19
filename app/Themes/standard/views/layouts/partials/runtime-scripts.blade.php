{{-- The public runtime in load order: chunks before the entry point that uses them, app.js last. `bundle` => one deferred bundle that `before` joins; otherwise one tag per file. --}}
@php
    $runtimeScripts = array_map(
        static fn (string $name): string => tt('assets/scripts/runtime/' . $name . '.js'),
        [
            'notifications-lists', 'notifications-surfaces', 'notifications-state', 'notifications',
            'modals',
            'ui-state-dom', 'ui-state-theme', 'ui-state-confirm', 'ui-state',
            'navigation-profile', 'navigation-priority', 'navigation',
            'htmx-csrf', 'htmx-errors', 'htmx-progress', 'htmx-styles', 'htmx-navigation', 'htmx-swap',
            'session', 'app',
        ],
    );
@endphp
@if ($bundle ?? false)
    @bundle(array_merge($before ?? [], $runtimeScripts), 'js')
@else
    @foreach ($runtimeScripts as $runtimeScript)
        @at($runtimeScript)
    @endforeach
@endif
