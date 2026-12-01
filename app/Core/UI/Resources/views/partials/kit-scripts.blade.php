{{-- Kit scripts in the given order. A family name stands for its chunks and entry point (the one home of these lists), any other name is one kit file.
     `bundle` => one deferred bundle, `module` => deferred module tags, else one tag per file. --}}
@php
    $kitFamilies = [
        'menu' => ['menu-core', 'menu-submenu', 'menu-popover', 'menu'],
        'toast' => ['toast-card', 'toast-stack', 'toast'],
        'tabs' => ['tabs-panels', 'tabs-listbox', 'tabs'],
        'choice' => ['choice-core', 'choice'],
    ];
    $kitScripts = [];
    foreach ($names as $kitName) {
        foreach ($kitFamilies[$kitName] ?? [$kitName] as $kitFile) {
            $kitScripts[] = 'Core/UI/Resources/assets/kit/' . $kitFile . '.js';
        }
    }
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
