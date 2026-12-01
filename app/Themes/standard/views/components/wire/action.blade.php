@props([
    'surface',
    'action',
    'params' => [],
    'confirm' => null,
])

<button
    type="button"
    {{ $attributes }}
    yoyo:ignore
    data-wire-surface="{{ $surface }}"
    data-wire-action="{{ $action }}"
    @if ($confirm) data-wire-confirm="{{ $confirm }}" @endif
    @foreach ($params as $key => $value)
        data-wire-param-{{ $key }}="{{ $value }}"
    @endforeach
>
    {{ $slot }}
</button>
