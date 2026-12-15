@php
    /** @var array $items */
    $level     = $level ?? 1;
    $maxLevels = $maxLevels ?? 2;
    $group     = $group ?? 'nested';
    $dropHint  = $dropHint ?? __('def.drag_here');
    $sortable  = $sortable ?? true;
@endphp
<ol
    class="flute-tree__list @if(!$sortable) flute-tree__list--static @endif"
    @if($sortable) data-sortable data-sortable-group="{{ $group }}" data-drop-hint="{{ $dropHint }}" @endif
>
    @foreach($items as $item)
        @php
            $iid      = $item['id'] ?? null;
            $ilabel   = $item['label'] ?? '';
            $imeta    = $item['meta'] ?? null;
            $iicon    = $item['icon'] ?? null;
            $ibadges  = $item['badges'] ?? [];
            $iactions = $item['actions'] ?? [];
            $children = $item['children'] ?? [];
            // A zone is a fixed root bucket (header + drop target), never dragged.
            $isZone   = !empty($item['zone']);
        @endphp
        <li
            class="sortable-list-item flute-tree__item @if($isZone) flute-tree__item--zone non-draggable @endif"
            data-id="{{ $iid }}"
        >
            <div class="flute-tree__row @if(!$isZone && $sortable) reorder-handle @endif">
                @if(!$isZone && $sortable)
                    <span class="flute-tree__grip" aria-hidden="true"><x-icon path="sl.linear.menu-dots" /></span>
                @endif

                @if(!empty($children) || $isZone)
                    <button
                        type="button"
                        class="toggle-children flute-tree__toggle"
                        aria-expanded="true"
                        aria-label="{{ __('def.toggle') }}"
                    >
                        <span class="icon-expanded"><x-icon path="sl.linear.alt-arrow-down" /></span>
                        <span class="icon-collapsed"><x-icon path="sl.linear.alt-arrow-right" /></span>
                    </button>
                @else
                    <span class="flute-tree__toggle-spacer" aria-hidden="true"></span>
                @endif

                @if($iicon)
                    <x-icon :path="$iicon" class="flute-tree__icon" />
                @endif

                @if(!empty($item['open']))
                    <button type="button" class="flute-tree__label flute-tree__open" data-flute-action="{{ $item['open'] }}" data-row-id="{{ $iid }}">{{ $ilabel }}</button>
                @else
                    <span class="flute-tree__label">{{ $ilabel }}</span>
                @endif
                @if($imeta)<span class="flute-tree__meta">{{ $imeta }}</span>@endif

                @if($isZone)
                    <span class="flute-tree__count">{{ count($children) }}</span>
                @endif

                @if(!empty($ibadges))
                    <span class="flute-tree__badges">
                        @foreach($ibadges as $badge)
                            <span
                                class="flute-badge flute-badge--{{ $badge['tone'] ?? 'muted' }}"
                                @if(!empty($badge['tooltip'])) data-tooltip="{{ $badge['tooltip'] }}" @endif
                            >
                                @if(!empty($badge['icon']))<x-icon :path="$badge['icon']" />@endif
                                @if(!empty($badge['label'])){{ $badge['label'] }}@endif
                            </span>
                        @endforeach
                    </span>
                @endif

                <span class="flute-tree__gap"></span>

                @if(!$isZone && $sortable)
                    <span class="flute-tree__moves">
                        <button type="button" class="js-move-up flute-tree__move" data-tooltip="{{ __('def.move_up') }}" aria-label="{{ __('def.move_up') }}">
                            <x-icon path="sl.linear.alt-arrow-up" />
                        </button>
                        <button type="button" class="js-move-down flute-tree__move" data-tooltip="{{ __('def.move_down') }}" aria-label="{{ __('def.move_down') }}">
                            <x-icon path="sl.linear.alt-arrow-down" />
                        </button>
                    </span>
                @endif

                @if(!empty($iactions))
                    <span class="flute-tree__actions">
                        @foreach($iactions as $action)
                            <button
                                type="button"
                                class="flute-tree__action flute-tree__action--{{ $action['color'] ?? 'default' }}"
                                data-flute-action="{{ $action['action'] }}"
                                data-row-id="{{ $iid }}"
                                @if(!empty($action['params'])) data-action-params='@json($action['params'])' @endif
                                @if(!empty($action['confirm'])) data-confirm="{{ $action['confirm'] }}" data-confirm-ok="{{ $action['label'] ?? '' }}" @endif
                                data-tooltip="{{ $action['label'] ?? '' }}"
                                aria-label="{{ $action['label'] ?? '' }}"
                            >
                                <x-icon :path="$action['icon'] ?? 'sl.linear.menu-dots'" />
                            </button>
                        @endforeach
                    </span>
                @endif
            </div>

            @if($level < $maxLevels || $isZone)
                @include('admin::ui.schema.sortable-branch', [
                    'items' => $children,
                    'group' => $group,
                    'level' => $isZone ? $level : $level + 1,
                    'maxLevels' => $maxLevels,
                    'dropHint' => $dropHint,
                    'sortable' => $sortable,
                ])
            @endif
        </li>
    @endforeach
</ol>
