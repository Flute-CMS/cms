@php
    $rowId = $row['id'] ?? null;
    $selectName = collect(['_name', 'name', 'title', 'label', 'url'])->map(static fn (string $key): mixed => $row[$key] ?? null)->first(static fn (mixed $value): bool => is_scalar($value) && $value !== '');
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
            <input type="checkbox" data-flute-select value="{{ $rowId }}" aria-label="{{ $selectName !== null ? __('def.select_row', ['name' => $selectName]) : __('def.select') }}">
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
            @php ob_start(); @endphp
            @if($column->cellView())
                @include($column->cellView(), array_merge(['value' => $value, 'row' => $row, 'column' => $column], $column->cellViewData()))
            @elseif($column->hasRenderer())
                {!! $cell !!}
            @elseif($badge)
                <span class="flute-badge">{{ $cell }}</span>
            @elseif($copy)
                <button type="button" class="flute-copyable" data-flute-copy="{{ $cell }}" data-tooltip="{{ __('def.copy') }}" aria-label="{{ __('def.copy') }} {{ $cell }}">{{ $cell }}</button>
            @else
                {{ $cell }}
            @endif
            @php
                $inner = trim((string) ob_get_clean());
                if ($loop->first) {
                    // `_name`: what the row is called when its first cell carries more than the name.
                    $rowName = isset($row['_name']) ? (string) $row['_name'] : mb_strimwidth(trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($inner)))), 0, 80, '…');
                }
                // The row's page as a real link (middle click, focus, Enter) — unless the cell brings a control of its own.
                $linked = $loop->first && !empty($row['_href'])
                    && preg_match('/<(a|button|input|select|textarea|label|details)\b|data-flute-/i', $inner) !== 1;
                // Stacked on a narrow screen, a cell with nothing in it is a labelled dash: it is left out there.
                $blank = !$loop->first
                    && in_array(trim(html_entity_decode(strip_tags($inner))), ['', '—', '-'], true)
                    && preg_match('/<(svg|img|input|button|select)\b/i', $inner) !== 1;
            @endphp
        <td data-col="{{ $column->key() }}" class="flute-table__td flute-table__td--{{ $align }} @if($column->getProp('extra')) flute-table__td--extra @endif @if($blank) is-blank @endif" @if($label !== '') data-label="{{ $label }}" @endif>
            @if($linked)<a class="flute-table__row-link" href="{{ $row['_href'] }}">{!! $inner !!}</a>@else{!! $inner !!}@endif
        </td>
    @endforeach
    @if(count($rowActions) > 0)
        @php
            $menuOnly = array_filter($rowActions, static fn($action) => $action->isInline() && $action->isVisibleFor($row)) === [];
        @endphp
        <td class="flute-table__td flute-table__td--actions @if($menuOnly) flute-table__td--menu-only @endif">
            <span class="flute-table__actions">
            @include('admin::ui.schema.partials.row-actions')
            </span>
        </td>
    @endif
    @if($expandable !== null)
        <td class="flute-table__td flute-table__td--expand">
            <button type="button" class="flute-table__expand-toggle" data-flute-expand-toggle aria-expanded="false" aria-label="{{ __('def.details') }}{{ ($rowName ?? '') !== '' ? ': ' . $rowName : '' }}">
                <x-icon path="sl.linear.alt-arrow-down" />
            </button>
        </td>
    @endif
</tr>
