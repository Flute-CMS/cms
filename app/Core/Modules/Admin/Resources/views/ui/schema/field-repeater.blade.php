@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    // Without JS: spare rows add, an emptied row goes, the position box reorders.
    // js/input/repeater.js takes over rows and hides the position box.
    $name    = (string) $component->getProp('name', $component->getId());
    $label   = $component->getProp('label');
    $help    = $component->getProp('help');
    $props   = ['columns' => $component->getProp('columns', [])];
    $columns = \Flute\Admin\UI\Form\Fields\Repeater::columns($props);
    $value   = $component->getProp('value', $component->getProp('default'));
    $rows    = is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
    $spare   = max(1, (int) $component->getProp('spare', 1));
    $maxRows = $component->getProp('maxRows');
    $i18n    = \Flute\Core\Localization\LocaleText::isMultilingual()
        && array_filter($columns, static fn(array $c): bool => !empty($c['translatable'])) !== [];
    $main    = array_filter($columns, static fn(array $c): bool => empty($c['detail']));
    $grid    = implode(' ', array_map(static fn(array $c): string => match ($c['type']) {
        'switch' => '64px',
        'number' => 'minmax(0, 1fr)',
        default => 'minmax(0, ' . (int) ($c['width'] ?? 2) . 'fr)',
    }, $main));
@endphp
<div class="flute-field flute-field--repeater" data-field="{{ $name }}" data-repeater
    @if(is_int($maxRows)) data-repeater-max="{{ $maxRows }}" @endif
    @if($i18n) data-i18n-field @endif
    style="--repeater-grid: {{ $grid }}">
    @if($label)
        <span class="flute-field__label" id="field-{{ $name }}-label">
            {{ $label }}
            @if($i18n) @include('admin::ui.schema.partials.i18n-tag') @endif
        </span>
    @endif
    <input type="hidden" name="{{ $name }}__present" value="1">
    <div class="flute-repeater" role="table" @if($label) aria-labelledby="field-{{ $name }}-label" @endif>
        <div class="flute-repeater__head" role="row">
            <span class="flute-repeater__order-head" role="columnheader">{{ __('admin.rows.position') }}</span>
            @foreach($main as $column)
                <span role="columnheader" @if(!empty($column['hint'])) data-tooltip="{{ __((string) $column['hint']) }}" @endif>{{ __((string) ($column['label'] ?? $column['key'])) }}</span>
            @endforeach
            <span class="flute-repeater__tools-head" aria-hidden="true"></span>
        </div>
        <div class="flute-repeater__rows" data-repeater-rows>
            @foreach($rows as $i => $row)
                @include('admin::ui.schema.partials.repeater-row', ['index' => $i, 'row' => $row, 'spareRow' => false])
            @endforeach
            @for($s = 0; $s < $spare; $s++)
                @include('admin::ui.schema.partials.repeater-row', ['index' => count($rows) + $s, 'row' => [], 'spareRow' => true])
            @endfor
        </div>
        <template data-repeater-template>
            @include('admin::ui.schema.partials.repeater-row', ['index' => '__i__', 'row' => [], 'spareRow' => false])
        </template>
    </div>
    <p class="flute-repeater__empty" data-repeater-empty hidden>{{ __($component->getProp('emptyLabel', 'admin.rows.empty')) }}</p>
    <button type="button" class="flute-ui-button flute-ui-button--secondary flute-ui-button--small flute-repeater__add" data-repeater-add hidden>
        <x-icon path="sl.linear.add-circle" />
        <span class="flute-ui-button__label">{{ __($component->getProp('addLabel', 'admin.rows.add')) }}</span>
    </button>
    @if($help)
        <small class="flute-field__help">{!! __($help) !!}</small>
    @endif
    <small class="flute-field__help flute-repeater__nojs" data-repeater-nojs>{{ __('admin.rows.spare') }}</small>
    <p class="flute-field__error" data-field-error="{{ $name }}" hidden></p>
</div>
