@php
    $ratio = in_array($settings['ratio'] ?? 'even', ['even', '60-40', '40-60', '70-30', '30-70'], true)
        ? $settings['ratio']
        : 'even';
    $gap = in_array($settings['gap'] ?? 'md', ['none', 'sm', 'md', 'lg'], true) ? $settings['gap'] : 'md';
    $align = in_array($settings['align'] ?? 'stretch', ['start', 'center', 'stretch'], true)
        ? $settings['align']
        : 'stretch';
    $mobile = ($settings['mobile'] ?? 'stack') === 'scroll' ? 'scroll' : 'stack';
@endphp
<div class="fs-row" data-fs-ratio="{{ $ratio }}" data-fs-gap="{{ $gap }}" data-fs-align="{{ $align }}"
    data-fs-mobile="{{ $mobile }}" data-fs-drop>
    @foreach ($children ?? [] as $child)
        {!! $child['html'] !!}
    @endforeach
</div>
