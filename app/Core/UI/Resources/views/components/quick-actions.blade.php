@props(['surface' => '', 'actions' => [], 'params' => [], 'menu' => false, 'label' => null, 'lead' => false, 'size' => 'sm', 'compact' => false, 'icons' => false, 'lazy' => false])
@php
    $actions = array_values(array_filter((array) $actions, static fn($action) => $action instanceof \Flute\Core\Players\Values\QuickAction));
    $params = array_filter((array) $params, static fn($value) => is_scalar($value) && (string) $value !== '');
    $asMenu = filter_var($menu, FILTER_VALIDATE_BOOLEAN);
    // lazy: the menu's items load on first open, so a list of rows asks no provider up front.
    $lazy = $asMenu && $surface !== '' && filter_var($lazy, FILTER_VALIDATE_BOOLEAN);
    // icons: primary actions as quiet glyphs (names in tooltips) for dense cards; secondary ones stay on the subject page.
    $asIcons = !$asMenu && filter_var($icons, FILTER_VALIDATE_BOOLEAN);
    $shown = array_values(array_filter($actions, static fn($action) => !$action->secondary));
    $folded = array_values(array_filter($actions, static fn($action) => $action->secondary));
    $lead = filter_var($lead, FILTER_VALIDATE_BOOLEAN);
    $sizeClass = in_array((string) $size, ['sm', 'lg'], true) ? ' button--' . $size : '';
    $look = static fn ($action, bool $first): string => match (true) {
        $lead && $first => $action->variant === 'danger' ? 'danger' : 'primary',
        $lead => 'tertiary',
        $action->variant === 'danger' => 'danger-soft',
        $action->variant === 'primary' => 'primary',
        default => 'secondary',
    };
    $GLOBALS['__fluteQuickActions'] = ($GLOBALS['__fluteQuickActions'] ?? 0) + 1;
    $menuId = 'quick-actions-' . substr(md5($surface . json_encode($params)), 0, 8) . '-' . $GLOBALS['__fluteQuickActions'];
@endphp
@if ($lazy)
    <span {{ $attributes->merge(['class' => 'quick-actions']) }}>
        <x-dropdown :id="$menuId" :label="$label ?: __('def.actions')" placement="bottom-end" :icon="filter_var($compact, FILTER_VALIDATE_BOOLEAN) ? 'sl.linear.menu-dots' : null"
            class="{{ trim(($lead || filter_var($compact, FILTER_VALIDATE_BOOLEAN) ? 'button--ghost' : '') . $sizeClass) }}"
            hx-get="{{ url(route('wire.fragment')) . '?' . http_build_query(['_surface' => $surface, '_fragment' => \Flute\Core\Surfaces\QuickActionSurface::MENU] + $params) }}"
            hx-trigger="click once" hx-target="#{{ $menuId }} [data-slot=dropdown-menu]" hx-swap="innerHTML" hx-select="unset" hx-disinherit="*" data-no-prefetch>
            <span class="menu-item menu-item--default" role="menuitem" aria-disabled="true" data-disabled="true">{{ __('def.loading') }}…</span>
        </x-dropdown>
    </span>
@elseif ($actions !== [])
    <span {{ $attributes->merge(['class' => 'quick-actions']) }}>
        @if ($asMenu)
            <x-dropdown :id="$menuId" :label="$label ?: __('def.actions')" placement="bottom-end" :icon="filter_var($compact, FILTER_VALIDATE_BOOLEAN) ? 'sl.linear.menu-dots' : null"
                class="{{ trim(($lead || filter_var($compact, FILTER_VALIDATE_BOOLEAN) ? 'button--ghost' : '') . $sizeClass) }}">
                @foreach ($actions as $action)
                    @include('ui::partials.quick-action', ['class' => 'menu-item menu-item--' . ($action->variant === 'danger' ? 'danger' : 'default'), 'role' => 'menuitem'])
                @endforeach
            </x-dropdown>
        @elseif ($asIcons)
            @foreach ($shown as $action)
                @include('ui::partials.quick-action', [
                    'class' => 'button button--sm button--' . ($action->variant === 'danger' ? 'danger-soft' : 'tertiary') . ($action->icon !== '' ? ' button--icon-only' : ''),
                    'role' => null,
                    'iconOnly' => $action->icon !== '',
                ])
            @endforeach
        @else
            @foreach ($shown as $action)
                @include('ui::partials.quick-action', ['class' => 'button' . $sizeClass . ' button--' . $look($action, $loop->first), 'role' => null])
            @endforeach
            @if ($folded !== [])
                <x-dropdown :id="$menuId" :label="$label ?: __('def.actions')" placement="bottom-end" icon="sl.linear.menu-dots" class="{{ trim('button--ghost' . $sizeClass) }}">
                    @foreach ($folded as $action)
                        @include('ui::partials.quick-action', ['class' => 'menu-item menu-item--' . ($action->variant === 'danger' ? 'danger' : 'default'), 'role' => 'menuitem'])
                    @endforeach
                </x-dropdown>
            @endif
        @endif
    </span>
@endif
