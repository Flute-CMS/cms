@php
    $gap = in_array($settings['gap'] ?? 'md', ['none', 'sm', 'md', 'lg'], true) ? $settings['gap'] : 'md';
    $align = in_array($settings['align'] ?? 'stretch', ['start', 'center', 'stretch'], true)
        ? $settings['align']
        : 'stretch';
@endphp
<div class="fs-stack" data-fs-gap="{{ $gap }}" data-fs-align="{{ $align }}" data-fs-drop>
    @foreach ($children ?? [] as $child)
        {!! $child['html'] !!}
    @endforeach
</div>
