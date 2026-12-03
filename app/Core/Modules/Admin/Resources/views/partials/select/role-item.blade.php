<div class="ts-opt--rich">
    @if($color = \Flute\Admin\UI\Support\PickerSources::color($item->color))
        <span class="ts-opt__color" style="background:{{ $color }}"></span>
    @endif
    <span>{{ $text }}</span>
</div>
