@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    // Nested drag-and-drop tree on the shared Sortable engine
    // (assets/js/sortable.js): it binds to [data-sortable] inside a
    // .sortable-container and, on reorder, fires `sortEnd` carrying the serialized
    // tree, which we persist with a plain hx-post (htmx adds the admin CSRF header
    // globally). The admin runtime's enhance() re-inits the engine on injected
    // content; on a full page load Sortable boots on DOMContentLoaded.
    //
    // Props:
    //   items      array of ['id'=>, 'label'=>, 'icon'=>?, 'meta'=>?, 'badges'=>[],
    //              'actions'=>[], 'children'=>[], 'zone'=>bool, 'open'=>? (action the label runs)]
    //   saveUrl    endpoint receiving POST { sortable: <json> } on reorder
    //   maxLevels  max nesting depth (default 2)
    //   group      sortable group name (default 'nested')
    //   emptyText  shown when there are no items
    //   addAction  wire action for the trailing "add item" row
    //   addLabel   label of that row
    //   hint       one-line usage hint rendered in the toolbar
    $id        = $component->getId() ?? 'sortable-tree';
    $items     = (array) $component->getProp('items', []);
    $saveUrl   = $component->getProp('saveUrl');
    $maxLevels = (int) $component->getProp('maxLevels', 2);
    $group     = $component->getProp('group', 'nested');
    $empty     = $component->getProp('emptyText', __('def.nothing_found'));
    $addAction = $component->getProp('addAction');
    $addLabel  = $component->getProp('addLabel', __('def.add'));
    $hint      = $component->getProp('hint');
    // Zone mode: several root buckets in one frame, each its own sortable
    // container (own group, depth limit and save endpoint) so items never cross
    // zones — different zones are different entities.
    $zones     = (array) $component->getProp('zones', []);
@endphp
<div class="flute-tree" data-flute-component="{{ $id }}" data-drag-scope>
    @if($hint || (!empty($items) && $maxLevels > 1))
        <div class="flute-tree__bar">
            @if($hint)
                <p class="flute-tree__hint">
                    <x-icon path="sl.linear.cursor" />
                    <span>{{ __($hint) }}</span>
                </p>
            @endif
            <span class="flute-tree__bar-gap"></span>
            @if($maxLevels > 1)
                <button type="button" class="js-expand-all flute-tree__barbtn">{{ __('def.expand_all') }}</button>
                <button type="button" class="js-collapse-all flute-tree__barbtn">{{ __('def.collapse_all') }}</button>
            @endif
        </div>
    @endif

    @if($zones !== [])
        @foreach($zones as $zone)
            @php
                $zoneItems = (array) ($zone['items'] ?? []);
                $zoneSortable = ($zone['sortable'] ?? true) !== false;
            @endphp
            <section class="flute-tree__zone">
                <header class="flute-tree__row flute-tree__zonehead">
                    @if(!empty($zone['icon']))<x-icon :path="$zone['icon']" class="flute-tree__icon" />@endif
                    <span class="flute-tree__label">{{ $zone['label'] ?? '' }}</span>
                    @if(!empty($zone['hint']))<span class="flute-tree__meta">{{ $zone['hint'] }}</span>@endif
                    <span class="flute-tree__count">{{ count($zoneItems) }}</span>
                    <span class="flute-tree__gap"></span>
                    @if(!empty($zone['addAction']))
                        <button type="button" class="flute-tree__zoneadd" data-flute-action="{{ $zone['addAction'] }}">
                            <x-icon path="sl.linear.add-circle" />
                            <span>{{ $zone['addLabel'] ?? __('def.add') }}</span>
                        </button>
                    @endif
                </header>

                <div
                    class="sortable-container flute-tree__body"
                    data-container-key="{{ $zone['id'] ?? $id }}"
                    data-max-levels="{{ (int) ($zone['maxLevels'] ?? $maxLevels) }}"
                    @if($zoneSortable && !empty($zone['saveUrl']))
                        hx-post="{{ $zone['saveUrl'] }}"
                        hx-trigger="sortEnd"
            hx-headers='{"X-CSRF-Token": "{{ csrf_token() }}"}'
                        hx-swap="none"
                        data-sortable-param="sortable" hx-vals='{"_tree": "{{ $id }}"}'
                    @endif
                >
                    @if($zoneItems === [])
                        <p class="flute-tree__zoneempty">{{ $zone['emptyText'] ?? $empty }}</p>
                    @else
                        @include('admin::ui.schema.sortable-branch', [
                            'items' => $zoneItems,
                            'group' => $zone['group'] ?? ($group . '-' . ($zone['id'] ?? '')),
                            'level' => 1,
                            'maxLevels' => (int) ($zone['maxLevels'] ?? $maxLevels),
                            'dropHint' => __('def.drag_here'),
                            'sortable' => $zoneSortable,
                        ])
                    @endif
                </div>
            </section>
        @endforeach
    @else
    <div
        class="sortable-container flute-tree__body"
        data-container-key="{{ $id }}"
        data-max-levels="{{ $maxLevels }}"
        @if($saveUrl)
            hx-post="{{ $saveUrl }}"
            hx-trigger="sortEnd"
            hx-headers='{"X-CSRF-Token": "{{ csrf_token() }}"}'
            hx-swap="none"
            data-sortable-param="sortable"
        @endif
    >
        @if(empty($items))
            <div class="flute-empty-state flute-empty-state--inline flute-tree__empty">
                <x-icon path="sl.linear.hamburger-menu" class="flute-empty-state__icon" />
                <p class="flute-empty-state__title">{{ $empty }}</p>
            </div>
        @else
            @include('admin::ui.schema.sortable-branch', [
                'items' => $items,
                'group' => $group,
                'level' => 1,
                'maxLevels' => $maxLevels,
                'dropHint' => __('def.drag_here'),
            ])
        @endif
    </div>
    @endif

    @if($addAction)
        <button type="button" class="flute-tree__add" data-flute-action="{{ $addAction }}">
            <x-icon path="sl.linear.add-circle" />
            <span>{{ __($addLabel) }}</span>
        </button>
    @endif
</div>
