@php
    $rowId = $row['id'] ?? null;
    // Grouped + groupDrop(): the row can be dragged onto another group header.
    $draggable = isset($groupKey) && $rowId !== null && $component->getGroupDrop() !== null;
@endphp
<tr
    class="flute-table__row @if($rowSurface !== null || $expandable !== null || !empty($row['_href'])) flute-table__row--clickable @endif"
    @if($rowId !== null) data-row-id="{{ $rowId }}" @endif
    {{-- `_href`: the row opens its own full page (detail/editor) instead of a drawer. --}}
    @if(!empty($row['_href'])) data-flute-href="{{ $row['_href'] }}"
    @elseif($rowSurface !== null && $rowId !== null) data-flute-surface-open="{{ $rowSurface }}" @endif
    @if($rowSurface !== null && ($surfaceParams = array_filter(['type' => $component->getProp('rowSurfaceType')]) + (array) $component->getProp('rowSurfaceParams', [])) !== []) data-surface-params='@json($surfaceParams)' @endif
    @if($expandable !== null && $rowId !== null) data-flute-expand="{{ $expandable }}" aria-expanded="false" @endif
    @if($draggable) draggable="true" data-flute-drag="{{ $groupKey }}" @endif
>
    @if($selectable)
        <td class="flute-table__td flute-table__td--select">
            <input type="checkbox" data-flute-select value="{{ $rowId }}" aria-label="{{ __('def.select') }}">
        </td>
    @endif
    @foreach($columns as $column)
        @php
            $align = $column->getProp('align', 'left');
            $value = $column->value($row);
            // A cell view receives the raw value; formatting it
            // first would force every object value to be
            // stringifiable for a string nobody renders.
            $cell  = $column->cellView() ? '' : $column->format($value, $row);
            $badge = (bool) $column->getProp('badge', false);
            $copy  = (bool) $column->getProp('copyable', false);
            // Narrow screens hide <thead> and stack each row; the head
            // label has to travel with the cell to stay readable.
            $label = $column->getProp('label') ? (string) __($column->getProp('label')) : '';
        @endphp
        <td data-col="{{ $column->key() }}" class="flute-table__td flute-table__td--{{ $align }} @if($column->getProp('extra')) flute-table__td--extra @endif" @if($label !== '') data-label="{{ $label }}" @endif>
            @php ob_start(); @endphp
            @if($column->cellView())
                @include($column->cellView(), array_merge(['value' => $value, 'row' => $row, 'column' => $column], $column->cellViewData()))
            @elseif($column->hasRenderer())
                {!! $cell !!}
            @elseif($badge)
                <span class="flute-badge">{{ $cell }}</span>
            @elseif($copy)
                <span class="flute-copyable" data-flute-copy="{{ $cell }}">{{ $cell }}</span>
            @else
                {{ $cell }}
            @endif
            @php
                $inner = trim((string) ob_get_clean());
                // The row's page as a real link (middle click, focus, Enter) — unless the cell brings a control of its own.
                $linked = $loop->first && !empty($row['_href'])
                    && preg_match('/<(a|button|input|select|textarea|label|details)\b|data-flute-/i', $inner) !== 1;
            @endphp
            @if($linked)<a class="flute-table__row-link" href="{{ $row['_href'] }}">{!! $inner !!}</a>@else{!! $inner !!}@endif
        </td>
    @endforeach
    @if(count($rowActions) > 0)
        <td class="flute-table__td flute-table__td--actions">
            <span class="flute-table__actions">
            @include('admin::ui.schema.partials.row-actions')
            </span>
        </td>
    @endif
    @if($expandable !== null)
        <td class="flute-table__td flute-table__td--expand">
            <button type="button" class="flute-table__expand-toggle" data-flute-expand-toggle aria-expanded="false" aria-label="{{ __('def.details') }}">
                <x-icon path="sl.linear.alt-arrow-down" />
            </button>
        </td>
    @endif
</tr>
