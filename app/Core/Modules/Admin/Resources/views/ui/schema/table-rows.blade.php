@php
    $colspan = count($columns) + ($selectable ? 1 : 0) + (count($rowActions) > 0 ? 1 : 0) + ($expandable !== null ? 1 : 0);
@endphp
        {{-- Only the grid scrolls: the toolbar, bulk bar and pagination stay put. --}}
        <div class="flute-table__scroll">
        <table class="flute-table__grid">
            <thead>
                <tr>
                    @if($selectable)
                        <th class="flute-table__th flute-table__th--select">
                            <input type="checkbox" data-flute-select-all aria-label="{{ __('def.select_all') }}">
                        </th>
                    @endif
                    @foreach($columns as $column)
                        @php
                            $key     = $column->key();
                            $align   = $column->getProp('align', 'left');
                            $width   = $column->getProp('width');
                            $isSort  = $column->isSortable();
                            $active  = $state->sort() === $key;
                            $dir     = $active ? $state->direction() : null;
                        @endphp
                        <th
                            data-col="{{ $key }}"
                            class="flute-table__th flute-table__th--{{ $align }} @if($isSort) flute-table__th--sortable @endif @if($column->getProp('extra')) flute-table__th--extra @endif"
                            @if($width) style="width: {{ $width }};" @endif
                            @if($active) aria-sort="{{ $dir === 'desc' ? 'descending' : 'ascending' }}" @endif
                        >
                            @if($isSort)
                                <a href="{{ $link($component->sortQuery($key)) }}" class="flute-table__sort">
                                    <span>{{ __($column->getProp('label')) }}</span>
                                    @if($column->getProp('hint'))<span class="flute-table__hint" data-tooltip="{{ __($column->getProp('hint')) }}"><x-icon path="sl.linear.info-circle" /></span>@endif
                                    @if($active)
                                        <x-icon :path="$dir === 'desc' ? 'sl.linear.alt-arrow-down' : 'sl.linear.alt-arrow-up'" />
                                    @else
                                        <x-icon path="sl.linear.sort-vertical" />
                                    @endif
                                </a>
                            @else
                                <span>{{ __($column->getProp('label')) }}</span>
                                @if($column->getProp('hint'))<span class="flute-table__hint" tabindex="0" aria-label="{{ __($column->getProp('hint')) }}" data-tooltip="{{ __($column->getProp('hint')) }}"><x-icon path="sl.linear.info-circle" /></span>@endif
                            @endif
                        </th>
                    @endforeach
                    @if(count($rowActions) > 0)
                        <th class="flute-table__th flute-table__th--actions">{{ __('def.actions') }}</th>
                    @endif
                    @if($expandable !== null)
                        <th class="flute-table__th flute-table__th--expand" aria-label="{{ __('def.details') }}"></th>
                    @endif
                </tr>
            </thead>
            @if($component->isGrouped())
                @foreach($component->groupedRows($rowList, $isFiltered ?? false) as $group)
                    <tbody class="flute-table__group" data-flute-group="{{ $group['key'] === '' ? '_' : $group['key'] }}" @if($group['collapsed']) data-collapsed @endif>
                        <tr class="flute-table__group-head">
                            <th colspan="{{ $colspan }}" scope="rowgroup">
                                @include('admin::ui.schema.table-group-head', ['group' => $group, 'component' => $component])
                            </th>
                        </tr>
                        @forelse($group['rows'] as $row)
                            @include('admin::ui.schema.table-row', ['groupKey' => $group['key']])
                        @empty
                            <tr class="flute-table__group-empty"><td colspan="{{ $colspan }}">{{ __($component->getProp('groupEmptyText', $component->getGroupDrop() !== null ? 'admin.table.group_empty' : 'admin.table.group_none')) }}</td></tr>
                        @endforelse
                    </tbody>
                @endforeach
            @else
            <tbody>
                @foreach($rowList as $row)
                    @include('admin::ui.schema.table-row')
                @endforeach
            </tbody>
            @endif
        </table>
        </div>

        @if($component->showsFooter())
            <div class="flute-table__footer">
                @include('admin::ui.schema.table-pagination', [
                    'component' => $component,
                    'link' => $link,
                    'page' => $page,
                    'pageCount' => $pageCount,
                    'total' => $total,
                ])
            </div>
        @endif
