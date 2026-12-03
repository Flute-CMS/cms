@php
    /** @var list<array<string, mixed>> $rowList */
    /** @var string $cardView */
    /** @var array<string, mixed> $cardViewData */
    /** @var list<\Flute\Admin\UI\Table\RowAction> $rowActions */
    /** @var string|null $rowSurface */
    /** @var string|null $expandable */
    /** @var bool $selectable */
    $expandable = $expandable ?? null;
@endphp
@if($component->isGrouped())
    @foreach($component->groupedRows($rowList, $isFiltered ?? false) as $group)
        <section class="flute-cardgroup" data-flute-group="{{ $group['key'] === '' ? '_' : $group['key'] }}" @if($group['collapsed']) data-collapsed @endif>
            @include('admin::ui.schema.table-group-head', ['group' => $group])
            <div class="flute-cardlist">
                @forelse($group['rows'] as $row)
                    @include('admin::ui.schema.table-card', ['groupKey' => $group['key']])
                @empty
                    <p class="flute-table__group-empty">{{ __($component->getProp('groupEmptyText', $component->getGroupDrop() !== null ? 'admin.table.group_empty' : 'admin.table.group_none')) }}</p>
                @endforelse
            </div>
        </section>
    @endforeach
@else
<div class="flute-cardlist">
    @foreach($rowList as $row)
        @include('admin::ui.schema.table-card')
    @endforeach
</div>
@endif
