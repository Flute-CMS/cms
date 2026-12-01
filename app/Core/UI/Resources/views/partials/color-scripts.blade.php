{{-- Load order matters: chunks first, the entry point last. --}}
@php
    $kitScripts = array_map(
        static fn (string $name): string => 'Core/UI/Resources/assets/kit/' . $name . '.js',
        ['color-model', 'color-popover', 'color-input', 'color'],
    );
@endphp
@if ($bundle ?? false)
    @bundle($kitScripts, 'js')
@else
    @foreach ($kitScripts as $kitScript)
        @if ($module ?? false)
            <script type="module" src="@at($kitScript, true)" @nonce></script>
        @else
            @at($kitScript)
        @endif
    @endforeach
@endif
