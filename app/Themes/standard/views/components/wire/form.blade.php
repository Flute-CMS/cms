@props([
    'surface',
    'action',
    'confirm' => null,
])

@php
    // Surface id and action name come from the backend; this component emits the wire plumbing.
    $wireEndpoint = url('/wire') . '?_surface=' . rawurlencode($surface) . '&_action=' . rawurlencode($action);
@endphp

{{-- No hx-*: yoyo:ignore so legacy runtime does not rewrite; flute-ui.js submit → /wire. --}}
<form
    {{ $attributes }}
    yoyo:ignore
    data-wire-surface="{{ $surface }}"
    data-wire-action="{{ $action }}"
    @if ($confirm) data-wire-confirm="{{ $confirm }}" @endif
    method="post"
    action="{{ $wireEndpoint }}"
>
    <input type="hidden" name="_csrf_token" value="{{ csrf_token() }}">
    <input type="hidden" name="_surface" value="{{ $surface }}">
    <input type="hidden" name="_action" value="{{ $action }}">
    {{ $slot }}
</form>
