{{-- The wire client (flute-ui.js) in load order: chunks first, the entry point last.
     `bundle` => one deferred bundle, with the `before` / `after` expressions joined into it. --}}
@php
    $wireScripts = array_map(
        static fn (string $name): string => 'Core/Template/Resources/js/' . $name . '.js',
        ['flute-ui-base', 'flute-ui-managers', 'flute-ui-forms', 'flute-ui-wire', 'flute-ui-htmx', 'flute-ui'],
    );
@endphp
@if ($bundle ?? false)
    @bundle([...$before ?? [], ...$wireScripts, ...$after ?? []], 'js')
@else
    @foreach ($wireScripts as $wireScript)
        @at($wireScript)
    @endforeach
@endif
