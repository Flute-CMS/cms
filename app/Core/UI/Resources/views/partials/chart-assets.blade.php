{{-- SVG charts on a public page: the sheet, then the chunks in load order. --}}
@at('Core/UI/Resources/assets/charts.scss')
@foreach (['format', 'tip', 'core', 'cartesian', 'round'] as $chunk)
    @at('Core/Modules/Admin/UI/Resources/assets/charts-' . $chunk . '.js')
@endforeach
