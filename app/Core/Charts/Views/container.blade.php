<div class="flute-viz" data-flute-chart="{{ json_encode($chart->toViz(), JSON_UNESCAPED_UNICODE) }}"
    style="--viz-h: {{ is_int($height) ? $height . 'px' : $height }}"></div>
