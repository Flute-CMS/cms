{{-- The controls kit in load order: chunks first, the entry point last. `bundle` => one deferred bundle, `module` => deferred module tags.
     `families` => the core, the named families and the entry: for a shell that runs its own controls (the admin). --}}
@php
    $kitFamilies = ['groups', 'fields', 'states', 'disclosure', 'menu', 'calendar', 'date-picker', 'table', 'data'];
    $kitFamilies = isset($families) ? array_values(array_intersect($kitFamilies, (array) $families)) : $kitFamilies;
    $kitScripts = array_map(
        static fn (string $name): string => 'Core/UI/Resources/assets/kit/' . $name . '.js',
        ['controls-core', ...array_map(static fn (string $family): string => 'controls-' . $family, $kitFamilies), 'controls'],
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
