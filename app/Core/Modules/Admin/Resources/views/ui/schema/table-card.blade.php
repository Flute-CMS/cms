@php
    $rowId = $row['id'] ?? null;
    $selectName = collect(['_name', 'name', 'title', 'label', 'url'])->map(static fn (string $key): mixed => $row[$key] ?? null)->first(static fn (mixed $value): bool => is_scalar($value) && $value !== '');
    $draggable = isset($groupKey) && $rowId !== null && $component->getGroupDrop() !== null;
    $hasActions = array_filter($rowActions, static fn ($action): bool => $action->isVisibleFor($row)) !== []
        || view()->exists($cardView . '-actions');
@endphp
<div
    class="flute-card @if($rowSurface !== null || $expandable !== null || !empty($row['url'])) flute-card--clickable @endif"
    @if($rowId !== null) data-row-id="{{ $rowId }}" @endif
    @if(!empty($row['url'])) data-flute-href="{{ $row['url'] }}" @elseif($rowSurface !== null && $rowId !== null) data-flute-surface-open="{{ $rowSurface }}" @endif
    @if($expandable !== null && $rowId !== null) data-flute-expand="{{ $expandable }}" aria-expanded="false" @endif
    @if($draggable) draggable="true" data-flute-drag="{{ $groupKey }}" @endif
>
    @if($selectable)
        <label class="flute-card__select">
            <input type="checkbox" data-flute-select value="{{ $rowId }}" aria-label="{{ $selectName !== null ? __('def.select_row', ['name' => $selectName]) : __('def.select') }}">
        </label>
    @endif
    <div class="flute-card__body">
        @include($cardView, array_merge(['row' => $row], $cardViewData))
    </div>
    @if($hasActions)
        <div class="flute-card__actions">
            @if(view()->exists($cardView . '-actions'))
                <div class="flute-card__actions-side">
                    @include($cardView . '-actions', array_merge(['row' => $row], $cardViewData))
                </div>
            @endif
            @include('admin::ui.schema.partials.row-actions')
        </div>
    @endif
</div>
