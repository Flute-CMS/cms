@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    $series = (array) $component->getProp('series', []);
    $labels = (array) $component->getProp('labels', []);
    $tone   = (string) $component->getProp('tone', 'accent');
@endphp
<div class="flute-sparkline-box" @if($component->getId()) data-flute-component="{{ $component->getId() }}" @endif>
    @include('admin::partials.sparkline', ['series' => $series, 'labels' => $labels, 'tone' => $tone])
</div>
