@php
    // One row of field-repeater: $name, $columns, $index (a number, or "__i__" in the template), $row, $spareRow.
    // Columns marked `detail` go to a second line of the row, each with its label, so a wide row stays readable.
    $base = $name . '[' . $index . ']';
    $position = is_int($index) ? $index + 1 : '';
@endphp
<div class="flute-repeater__row" role="row" data-repeater-row @if($spareRow) data-repeater-spare @endif>
    <input class="flute-field__control flute-repeater__order" type="number" step="any" inputmode="numeric"
        name="{{ $base }}[_order]" value="{{ $position }}" aria-label="{{ __('admin.rows.position') }}" data-repeater-order>
    @foreach($columns as $column)
        @continue(!empty($column['detail']))
        @include('admin::ui.schema.partials.repeater-cell', ['detail' => false])
    @endforeach
    <div class="flute-repeater__tools" role="cell">
        <button type="button" class="flute-repeater__tool" data-repeater-up aria-label="{{ __('admin.rows.up') }}" data-tooltip="{{ __('admin.rows.up') }}">
            <x-icon path="sl.linear.alt-arrow-up" />
        </button>
        <button type="button" class="flute-repeater__tool" data-repeater-down aria-label="{{ __('admin.rows.down') }}" data-tooltip="{{ __('admin.rows.down') }}">
            <x-icon path="sl.linear.alt-arrow-down" />
        </button>
        <button type="button" class="flute-repeater__tool" data-repeater-remove aria-label="{{ __('admin.rows.remove') }}" data-tooltip="{{ __('admin.rows.remove') }}">
            <x-icon path="sl.linear.trash-bin-trash" />
        </button>
    </div>
    @if(array_filter($columns, static fn(array $c): bool => !empty($c['detail'])) !== [])
        <div class="flute-repeater__detail" role="cell">
            @foreach($columns as $column)
                @continue(empty($column['detail']))
                @include('admin::ui.schema.partials.repeater-cell', ['detail' => true])
            @endforeach
        </div>
    @endif
</div>
