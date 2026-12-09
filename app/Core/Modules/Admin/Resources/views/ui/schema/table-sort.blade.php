{{-- Phone-only: the hidden header's sort links move into one select, the same links a header click builds. --}}
@php
    /** @var \Flute\Admin\UI\Table\Table $component */
    /** @var callable $link */
    $sortState = $component->getState();
    $sortOptions = [];
    foreach ($component->getColumns() as $sortColumn) {
        if (!$sortColumn->isSortable()) {
            continue;
        }
        $sortLabel = (string) __($sortColumn->getProp('label'));
        foreach (['asc', 'desc'] as $sortDir) {
            $sortOptions[] = [
                'active' => $sortState->sort() === $sortColumn->key() && $sortState->direction() === $sortDir,
                'label' => __('admin.pager.sort_' . $sortDir, ['column' => $sortLabel]),
                'href' => $link($component->paginationQuery(['sort' => $sortColumn->key(), 'dir' => $sortDir, 'page' => 1])),
            ];
        }
    }
    $sortActive = array_filter($sortOptions, static fn (array $o): bool => $o['active']) !== [];
@endphp
@if($sortOptions !== [])
    <span class="flute-table__phone-sort">
        <span class="flute-table__filter-label flute-table__phone-sort-label" aria-hidden="true">{{ __('admin.pager.sort') }}</span>
        <select data-flute-href-select data-select data-mode="static" data-searchable="false" data-positioning="dropdown" aria-label="{{ __('admin.pager.sort') }}">
            @unless($sortActive)
                <option value="" selected>{{ __('admin.pager.sort') }}</option>
            @endunless
            @foreach($sortOptions as $i => $option)
                <option value="{{ $i }}" data-href="{{ $option['href'] }}" @if($option['active']) selected @endif>{{ $option['label'] }}</option>
            @endforeach
        </select>
    </span>
@endif
