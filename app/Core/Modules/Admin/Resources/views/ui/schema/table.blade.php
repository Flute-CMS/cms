@php
    /** @var \Flute\Admin\UI\Table\Table $component */
    /** @var callable $render */
    use Flute\Admin\UI\Table\Column;

    $id         = $component->getId() ?? '';
    $ns         = $id;                          // table id doubles as query namespace
    $state      = $component->getState();
    $columns    = $component->getColumns();
    $rows       = $component->getRows();
    $rowActions = $component->getRowActions();
    $bulkActions= $component->getBulkActions();
    $filters    = $component->getFilters();
    $selectable = $component->isSelectable();
    $rowSurface = $component->getRowSurface();
    $expandable = $component->getExpandable();
    $cardView   = $component->getCardView();
    $emptyText  = (string) $component->getProp('emptyText', 'No records found.');
    $total      = $component->getTotal();
    $page       = $state->page();
    $pageCount  = $component->pageCount();
    $searchVal  = $state->search();

    // Build a link path from the current request path + a namespaced query array.
    $basePath = request()?->getPathInfo() ?? '';
    $link = static function (array $query) use ($basePath): string {
        return $query === [] ? $basePath : $basePath . '?' . http_build_query($query);
    };

    // Count rows for the empty check without consuming a generator twice.
    $rowList = is_array($rows) ? $rows : iterator_to_array($rows);
    $hasRows = count($rowList) > 0;

    // An empty result under a search or filter is NOT an empty table: showing the
    // "create your first one" onboarding there tells the user the data is gone.
    $searchTerm = trim((string) $searchVal);
    // A filter that only picks which list is shown (a queue tab) does not make an empty list "no results".
    $activeFilters = array_filter(
        array_diff_key($state->filters(), array_fill_keys((array) $component->getProp('viewFilter', []), true)),
        static fn ($value): bool => $value !== '' && $value !== null && $value !== [],
    );
    $isFiltered = $searchTerm !== '' || $activeFilters !== [];
    // Reset drops this table's own query keys and keeps the rest of the page's.
    // `_fragment`/`_action` must go too: this markup is often rendered inside a
    // fragment request, and carrying that key over would send the reset link to
    // the chrome-less fragment route.
    $resetHref = $link(array_filter(
        request()?->query->all() ?? [],
        static fn ($key): bool => !str_starts_with((string) $key, $ns . '_')
            && !in_array($key, ['_fragment', '_action'], true),
        ARRAY_FILTER_USE_KEY,
    ));
@endphp
<div class="flute-table @if($component->isGrouped()) flute-table--grouped @endif @if($component->getProp('compact')) flute-table--compact @endif @if($cardView !== null) flute-table--cards @endif" data-flute-component="{{ $id }}" @if($component->getGroupDrop()) data-flute-group-drop="{{ $component->getGroupDrop() }}" @endif>
    @php
        $headerTitle = $component->getProp('headerTitle');
        $headerDesc  = $component->getProp('headerDescription');
        $headerActions = (array) $component->getProp('headerActions', []);
    @endphp
    @if($headerTitle || $headerActions !== [])
        <div class="flute-table__header">
            <div class="flute-table__header-copy">
                @if($headerTitle)
                    <h2 class="flute-table__header-title">{{ __($headerTitle) }}</h2>
                @endif
                @if($headerDesc)
                    <p class="flute-table__header-desc">{{ __($headerDesc) }}</p>
                @endif
            </div>
            @if($headerActions !== [])
                <div class="flute-table__header-actions">
                    @foreach($headerActions as $headerAction)
                        @if(!empty($headerAction['post']))
                            <form method="post" class="flute-more__form" action="{{ $headerAction['post'] }}" data-flute-form="{{ md5($headerAction['post'] . json_encode($headerAction['fields'])) }}">
                                <input type="hidden" name="x-csrf-token" value="{{ csrf_token() }}">
                                @foreach($headerAction['fields'] as $fieldName => $fieldValue)
                                    <input type="hidden" name="{{ $fieldName }}" value="{{ $fieldValue }}">
                                @endforeach
                                <button type="submit" class="flute-ui-button flute-ui-button--ghost flute-ui-button--sm">
                                    <span class="flute-ui-button__label">{{ __($headerAction['label']) }}</span>
                                </button>
                            </form>
                        @elseif(!empty($headerAction['href']))
                            <a class="flute-ui-button flute-ui-button--secondary flute-ui-button--sm" href="{{ $headerAction['href'] }}">
                                @if($headerAction['icon'])<x-icon :path="$headerAction['icon']" />@endif
                                <span class="flute-ui-button__label">{{ __($headerAction['label']) }}</span>
                            </a>
                        @else
                            <button type="button" class="flute-ui-button flute-ui-button--{{ $headerAction['variant'] ?? 'secondary' }} flute-ui-button--sm"
                                data-flute-surface-open="{{ $headerAction['surface'] }}"
                                @if($headerAction['params'] !== []) data-surface-params='@json($headerAction['params'])' @endif>
                                @if($headerAction['icon'])<x-icon :path="$headerAction['icon']" />@endif
                                <span class="flute-ui-button__label">{{ __($headerAction['label']) }}</span>
                            </button>
                        @endif
                    @endforeach
                </div>
            @endif
        </div>
    @endif
    {{-- An empty store has nothing to search or lay out; a table with filter tabs keeps them, a tab may be what is empty. --}}
    @if($hasRows || $isFiltered || $component->getProp('viewFilter') !== null)
        @include('admin::ui.schema.table-filters', [
            'filters' => $filters,
            'component' => $component,
            'state' => $state,
            'ns' => $ns,
            'basePath' => $basePath,
            'searchVal' => $searchVal,
            'link' => $link,
        ])
    @endif

    @if($hasRows && $cardView !== null)
        @include('admin::ui.schema.table-cards', [
            'rowList' => $rowList,
            'cardView' => $cardView,
            'cardViewData' => $component->getCardViewData(),
            'rowActions' => $rowActions,
            'rowSurface' => $rowSurface,
            'expandable' => $expandable,
            'selectable' => $selectable,
        ])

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
    @elseif($hasRows)
        @include('admin::ui.schema.table-rows', [
            'component' => $component,
            'link' => $link,
            'page' => $page,
            'pageCount' => $pageCount,
            'total' => $total,
            'rowList' => $rowList,
            'columns' => $columns,
            'rowActions' => $rowActions,
            'rowSurface' => $rowSurface,
            'expandable' => $expandable,
            'selectable' => $selectable,
        ])
    @elseif($isFiltered)
        @include('admin::ui.schema.table-empty', [
            'emptyText' => 'admin.empty.no_results',
            'emptyHint' => $searchTerm !== '' ? 'admin.empty.no_results_for' : 'admin.empty.no_results_hint',
            'emptyHintParams' => ['query' => $searchTerm],
            'emptyIcon' => 'sl.linear.magnifer',
            'emptyResetHref' => $resetHref,
            'colspan' => count($columns),
        ])
    @elseif($component->getEmptyView() !== null)
        @include($component->getEmptyView(), $component->getEmptyViewData())
    @else
        @include('admin::ui.schema.table-empty', [
            'emptyText' => $emptyText,
            'emptyHint' => $component->getProp('emptyHint'),
            'emptyIcon' => $component->getProp('emptyIcon', 'sl.linear.inbox'),
            'emptyAction' => $component->getProp('emptyAction'),
            'emptyDocs' => $component->getProp('emptyDocs'),
            'emptyLink' => $component->getProp('emptyLink'),
            'colspan' => count($columns),
        ])
    @endif
    @if($selectable && count($bulkActions) > 0)
        @php
            // Up to four actions sit in the bar; past that the first three stay and
            // the rest fold into the same quiet "…" menu rows use.
            $bulkInline = count($bulkActions) > 4 ? array_slice($bulkActions, 0, 3) : $bulkActions;
            $bulkMenu = array_map(static fn ($bulk): array => [
                'label' => $bulk->getProp('label'),
                'icon' => $bulk->getProp('icon'),
                'danger' => $bulk->getProp('color') === 'danger',
                'data' => array_filter([
                    'flute-bulk-action' => $bulk->name(),
                    'confirm' => $bulk->needsConfirmation() ? __((string) $bulk->getProp('confirmText', 'def.are_you_sure')) : null,
                ]),
            ], array_slice($bulkActions, count($bulkInline)));
        @endphp
        {{-- Floating selection bar, fixed so the grid never shifts. Last in the card: Tab reaches it after the rows. --}}
        <span class="flute-table__bulk-live" data-flute-bulk-live aria-live="polite" aria-atomic="true"></span>
        <div class="flute-table__bulk-bar" data-flute-bulk-bar role="region" aria-label="{{ __('admin.bulk.region') }}"
            data-count-template="{{ __('admin.bulk.selected_count') }}" hidden>
            <span class="flute-table__bulk-count" data-flute-bulk-count>0</span>
            <span class="flute-table__bulk-actions">
                @foreach($bulkInline as $bulk)
                    <button
                        type="button"
                        class="flute-table__bulk-action flute-table__bulk-action--{{ $bulk->getProp('color', 'default') }}"
                        data-flute-bulk-action="{{ $bulk->name() }}"
                        @if($bulk->needsConfirmation()) data-confirm="{{ __((string) $bulk->getProp('confirmText', 'def.are_you_sure')) }}" @endif
                    >
                        @if($bulk->getProp('icon'))<x-icon :path="$bulk->getProp('icon')" />@endif
                        <span>{{ __($bulk->getProp('label')) }}</span>
                    </button>
                @endforeach
                @if($bulkMenu !== [])
                    <x-admin::more-menu :items="$bulkMenu" :quiet="true" />
                @endif
            </span>
            <button type="button" class="flute-table__bulk-clear" data-flute-bulk-clear
                aria-label="{{ __('admin.bulk.clear_selection') }}" data-tooltip="{{ __('admin.bulk.clear_selection') }} · Esc">
                <x-icon path="sl.linear.close-circle" />
            </button>
        </div>
    @endif
</div>
