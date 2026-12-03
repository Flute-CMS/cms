@props(['variant' => 'primary', 'columns' => [], 'rows' => [], 'caption' => null, 'empty' => null, 'resizable' => false, 'resizeLabel' => null, 'stack' => false])
@php
    // Kit ships exactly two table looks and defaults to primary;
    // a bare `table-root` is neither, so the modifier is never optional.
    $variant = $variant === 'secondary' ? 'secondary' : 'primary';
    // Resizable columns imply the resizable container (it replaces the scroll container); hand-written markup opts in by prop.
    $resizable = filter_var($resizable, FILTER_VALIDATE_BOOLEAN) || (bool) array_filter(array_column($columns, 'resizable'));
    $columnCount = max(1, count($columns));
    $stack = filter_var($stack, FILTER_VALIDATE_BOOLEAN);
@endphp
@php($hasMarkup = trim((string) $slot) !== '' || isset($head) || isset($body) || isset($foot))
<div {{ $attributes->merge(['class' => 'table-root table-root--' . $variant . ($stack ? ' table-root--stack' : '')]) }}><div class="{{ $resizable ? 'table__resizable-container' : 'table__scroll-container' }}">
<table class="table__content">
@if($caption)<caption>{{ $caption }}</caption>@endif
@if($hasMarkup)
    {{ $head ?? '' }}{{ $body ?? $slot }}{{ $foot ?? '' }}
@else
    @if($columns)<thead class="table__header"><tr>@foreach($columns as $column)<th class="table__column" @if(!empty($column['sortable'])) data-allows-sorting="true" aria-sort="none" @endif>@if(!empty($column['sortable']))<button type="button" class="table__sortable-column-header" data-table-sort="{{ $loop->index }}">{{ $column['label'] ?? $column['field'] ?? '' }}<span class="table__sortable-column-indicator" aria-hidden="true" hidden><x-icon path="tb.outline.selector" /></span></button>@else{{ $column['label'] ?? $column['field'] ?? '' }}@endif @if(!empty($column['resizable']))<div class="table__column-resizer" role="separator" aria-orientation="vertical" tabindex="0" aria-label="{{ $resizeLabel ?? __('def.resize_column') }}"></div>@endif</th>@endforeach</tr></thead>@endif
    <tbody class="table__body">@php($rowList = array_values($rows))@forelse($rowList as $i => $row)@php($level = (int) ($row['_level'] ?? 1))@php($isParent = isset($rowList[$i + 1]) && (int) ($rowList[$i + 1]['_level'] ?? 1) > $level)<tr class="table__row" data-row-level="{{ $level }}" @if($isParent) data-tree-parent data-expanded="true" @endif @if(!empty($row['_selected'])) data-selected="true" @endif @if(!empty($row['_disabled'])) aria-disabled="true" @endif @if($level > 1) style="--table-row-level: {{ $level }}" @endif>@foreach($columns as $column)<td class="table__cell" @if($stack) data-label="{{ $column['label'] ?? '' }}" @endif @if(!empty($column['tree'])) data-tree-column @endif>@if(!empty($column['tree']) && $isParent)<button type="button" class="table__tree-toggle" data-table-tree-toggle aria-label="{{ __('def.toggle') }}" aria-expanded="true"><x-icon path="sl.linear.alt-arrow-right" /></button>@endif{!! !empty($column['raw']) ? ($row[$column['field']] ?? '') : e($row[$column['field']] ?? '') !!}</td>@endforeach</tr>@empty<tr class="table__row"><td class="table__cell" colspan="{{ $columnCount }}">{{ $empty ?? '' }}</td></tr>@endforelse @isset($loadMore)<tr class="table__row table__load-more"><td class="table__cell" colspan="{{ $columnCount }}"><div class="table__load-more-content">{{ $loadMore }}</div></td></tr>@endisset</tbody>
@endif
</table>
</div>
@isset($footer)<div class="table__footer">{{ $footer }}</div>@endisset
</div>
