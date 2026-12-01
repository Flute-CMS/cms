{{-- The overlay kit in load order: chunks first, the entry point last. `bundle` => one deferred bundle, `module` => deferred module tags. --}}
@php
    $kitScripts = array_map(
        static fn (string $name): string => 'Core/UI/Resources/assets/kit/' . $name . '.js',
        ['overlay-motion', 'overlay-dialog', 'overlay-tooltip', 'overlay-popover', 'overlay'],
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
