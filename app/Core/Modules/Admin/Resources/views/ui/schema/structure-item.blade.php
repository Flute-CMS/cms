@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    /** @var callable $render */
    // Every control is a kit field of the zone form (names i<key>_* / s<key>_*).
    $key = (string) $component->getProp('key');
    $level = (int) $component->getProp('level', 1);
    $max = (int) $component->getProp('max', 1);
    $zone = (string) $component->getProp('zone');
    $social = $zone === 'social';
    $slots = ['icon' => [], 'row' => [], 'panel' => []];
    $kids = [];
    foreach ($component->getChildren() as $child) {
        if ($child->getType() === 'structure-item') {
            $kids[] = $child;
        } else {
            $slots[$child->getProp('slot', 'row')][] = $child;
        }
    }
    $m = 'admin-structure.menu.';
    $menu = $social
        ? [
            ['label' => $m . 'up', 'icon' => 'sl.linear.arrow-up', 'data' => ['op' => 'up']],
            ['label' => $m . 'down', 'icon' => 'sl.linear.arrow-down', 'data' => ['op' => 'down']],
            ['label' => $m . 'delete', 'icon' => 'sl.linear.trash-bin-trash', 'danger' => true, 'data' => ['op' => 'delete']],
        ]
        : array_values(array_filter([
            ['label' => $m . 'settings', 'icon' => 'sl.linear.tuning-2', 'data' => ['op' => 'settings']],
            $max > 1 ? ['label' => $zone === 'foot' ? $m . 'add_link' : $m . 'add_child', 'icon' => 'sl.linear.add-circle', 'data' => ['op' => 'child']] : null,
            ['label' => $m . 'duplicate', 'icon' => 'sl.linear.copy', 'data' => ['op' => 'duplicate']],
            ['label' => $m . 'up', 'icon' => 'sl.linear.arrow-up', 'data' => ['op' => 'up']],
            ['label' => $m . 'down', 'icon' => 'sl.linear.arrow-down', 'data' => ['op' => 'down']],
            $max > 1 ? ['label' => $m . 'indent', 'icon' => 'sl.linear.arrow-right', 'data' => ['op' => 'indent']] : null,
            $max > 1 ? ['label' => $m . 'outdent', 'icon' => 'sl.linear.arrow-left', 'data' => ['op' => 'outdent']] : null,
            ['label' => $m . 'delete', 'icon' => 'sl.linear.trash-bin-trash', 'danger' => true, 'data' => ['op' => 'delete']],
        ]));
@endphp
<li class="sortable-list-item stree__item" data-id="{{ $key }}" data-structure-item data-level="{{ $level }}">
    <div class="stree__row">
        <span class="stree__grip reorder-handle" aria-hidden="true"><x-icon path="sl.linear.hamburger-menu" /></span>
        <div class="stree__icon">@foreach($slots['icon'] as $field){!! $render($field) !!}@endforeach</div>
        <div class="stree__fields">@foreach($slots['row'] as $field){!! $render($field) !!}@endforeach</div>
        <span class="stree__chips" data-structure-chips></span>
        @if($slots['panel'] !== [])
            <button type="button" class="stree__toggle" data-op="settings" aria-expanded="false" aria-label="{{ __($m . 'settings') }}" data-tooltip="{{ __($m . 'settings') }}"><x-icon path="sl.linear.alt-arrow-down" /></button>
        @endif
        <x-admin::more-menu :items="$menu" :quiet="true" />
    </div>
    @if($slots['panel'] !== [])
        <div class="stree__panel" data-structure-panel hidden>
            @foreach($slots['panel'] as $field){!! $render($field) !!}@endforeach
            <div class="stree__panel-foot">
                <button type="button" class="flute-ui-button flute-ui-button--ghost flute-ui-button--small stree__delete" data-op="delete">{{ __($m . 'delete_item') }}</button>
            </div>
        </div>
    @endif
    @if(!$social && $level < $max)<ol class="stree__branch">@foreach($kids as $kid){!! $render($kid) !!}@endforeach</ol>@endif
</li>
