@php
    $children = $children ?? [];
    $name = 'acc-' . substr(md5(implode(',', array_column($children, 'id'))), 0, 8);
    $multiple = !empty($settings['multiple']);
@endphp
<div class="fs-accordion" data-fs-multiple="{{ $multiple ? '1' : '' }}">
    @foreach ($children as $child)
        @php
            $label = trim((string) ($child['settings']['label'] ?? ''));
            $open = !empty($child['settings']['open']);
        @endphp
        <details class="fs-accordion__item" @if (!$multiple) name="{{ $name }}" @endif @if ($open) open @endif>
            <summary class="fs-accordion__head">
                <span>{{ $label === '' ? __('sections.catalog.layout_panel.label') : $label }}</span>
                <x-icon path="sl.linear.alt-arrow-down" class="fs-accordion__caret" aria-hidden="true" />
            </summary>
            {!! $child['html'] !!}
        </details>
    @endforeach
</div>
