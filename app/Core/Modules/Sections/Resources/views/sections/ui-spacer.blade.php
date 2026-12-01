@php
    $size = in_array($settings['size'] ?? 'm', ['s', 'm', 'l', 'xl'], true) ? $settings['size'] : 'm';
@endphp
<div class="fs-spacer__gap" data-fs-size="{{ $size }}" aria-hidden="true"></div>
