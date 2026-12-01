@php
    /** @var array{key: string, label: string, color: ?string, meta: ?string, rows: list<array>, collapsed: bool, ungrouped: bool} $group */
    /** @var \Flute\Admin\UI\Table\Table $component */
    $count = count($group['rows']);
    // The colour lands in a style attribute: a hex value or a theme variable, nothing that could close the declaration.
    $dot = is_string($group['color']) && preg_match('/^(#[0-9a-f]{3,8}|var\(--[a-z0-9-]+\))$/i', $group['color']) === 1
        ? $group['color']
        : null;
@endphp
<div class="flute-table__group-bar">
    <button type="button" class="flute-table__group-toggle" data-flute-group-toggle
        aria-expanded="{{ $group['collapsed'] ? 'false' : 'true' }}">
        <x-icon path="sl.linear.alt-arrow-down" class="flute-table__group-chevron" />
        @if($dot)
            {{-- DB colour on a dot only: never as text, so no contrast issue. --}}
            <span class="flute-table__group-dot" style="--group-color: {{ $dot }}"></span>
        @endif
        <span class="flute-table__group-name">{{ __($group['label']) }}</span>
        <span class="flute-table__group-count">{{ $count }}</span>
    </button>
    @if($group['meta'])
        <span class="flute-table__group-meta">{{ $group['meta'] }}</span>
    @endif
    @if(!$group['ungrouped'] && count($component->getGroupActions()) > 0)
        @php
            // Only a text action marked inline() stays visible; the rest live in the group's "…" menu.
            $inline = [];
            $menu = [];
            foreach ($component->getGroupActions() as $action) {
                if (!$action->isVisibleFor($group)) {
                    continue;
                }
                if ($action->isInline()) {
                    $inline[] = $action;
                    continue;
                }
                $menu[] = array_filter([
                    'label' => $action->getProp('label'),
                    'icon' => $action->getProp('icon'),
                    'action' => $action->name(),
                    'rowId' => $group['key'],
                    'params' => $action->getProp('params'),
                    'confirm' => $action->needsConfirmation() ? $action->getProp('confirmText', __('def.are_you_sure')) : null,
                    'danger' => $action->getProp('color') === 'danger',
                ], static fn($v) => $v !== null && $v !== false && $v !== []);
            }
        @endphp
        <span class="flute-table__group-actions">
            @foreach($inline as $action)
                <button type="button"
                    class="flute-ui-button flute-ui-button--ghost flute-ui-button--small"
                    data-flute-action="{{ $action->name() }}"
                    data-row-id="{{ $group['key'] }}"
                    @if($action->getProp('params')) data-action-params='@json($action->getProp('params'))' @endif
                    @if($action->needsConfirmation()) data-confirm="{{ $action->getProp('confirmText', __('def.are_you_sure')) }}" @endif>
                    {{ __($action->getProp('label')) }}
                </button>
            @endforeach
            <x-admin::more-menu :items="$menu" :quiet="true" />
        </span>
    @endif
</div>
