@php
    $min = in_array($settings['min'] ?? '18', ['14', '18', '22', '26'], true) ? $settings['min'] : '18';
    $gap = in_array($settings['gap'] ?? 'md', ['none', 'sm', 'md', 'lg'], true) ? $settings['gap'] : 'md';
@endphp
<div class="fs-grid" data-fs-gap="{{ $gap }}" style="--fs-grid-min: {{ $min }}rem" data-fs-drop>
    @foreach ($children ?? [] as $child)
        {!! $child['html'] !!}
    @endforeach
</div>
