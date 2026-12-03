@php
    $level = in_array($settings['level'] ?? 'h2', ['h2', 'h3', 'h4'], true) ? $settings['level'] : 'h2';
@endphp
<{{ $level }} class="fs-heading__text" data-fs-slot="title">{{ $settings['text'] ?? '' }}</{{ $level }}>
