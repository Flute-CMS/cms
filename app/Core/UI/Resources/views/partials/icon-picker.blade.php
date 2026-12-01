{{-- The one icon picker (window.FluteIconPicker): the admin shell, the Studio shell and
     <x-icon-field> include it, `@once` keeps it to one copy per render. Config + chrome glyphs
     are server data; the styles read --ip-* locals that each host maps to its palette. --}}
@once('flute-icon-picker')
@php
    $_ipKeys = [
        'title', 'search', 'filters', 'pack_label', 'style_label', 'all_packs', 'close',
        'count_one', 'count_few', 'count_many', 'count_other',
        'found_one', 'found_few', 'found_many', 'found_other',
        'section_current', 'section_recent', 'section_popular',
        'empty_title', 'empty_hint', 'empty_suggest', 'empty_all', 'error', 'retry',
        'none_selected', 'copy_key', 'copied', 'sample', 'on_light', 'on_dark',
        'choose', 'remove', 'cancel', 'keys_move', 'keys_pick', 'keys_close',
    ];
    $_ipStyles = [
        'regular', 'thin', 'light', 'bold', 'fill', 'duotone', 'linear', 'outline',
        'bold-duotone', 'line-duotone', 'broken', 'solid', 'filled', 'brands',
    ];
    $_ip = [
        'urls' => [
            // `v` busts the browser's max-age cache when the served data changes.
            'all' => (string) url('/admin/api/icons/all') . '?v=2',
            'batch' => (string) url('/admin/api/icons/batch-render') . '?v=2',
        ],
        'locale' => app()->getLang(),
        'text' => array_combine($_ipKeys, array_map(
            static fn(string $key): string => __('admin.icon_picker.' . $key),
            $_ipKeys,
        )),
        'styles' => array_combine($_ipStyles, array_map(
            static fn(string $key): string => __('admin.icon_picker.styles.' . $key),
            $_ipStyles,
        )),
        // Solar calls its filled set "bold".
        'packStyles' => ['sl' => ['bold' => __('admin.icon_picker.styles.solid')]],
    ];
@endphp
<script type="application/json" id="flute-icon-picker-config">{!! json_encode($_ip, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
@foreach (['search' => 'sl.linear.magnifer', 'filter' => 'sl.linear.tuning-2', 'chevron' => 'sl.linear.alt-arrow-down'] as $_key => $_path)
    <template data-flute-icon-picker-icon="{{ $_key }}"><x-icon path="{{ $_path }}" /></template>
@endforeach
@at('Core/UI/Resources/assets/icon-picker/icon-picker.css')
@at('Core/UI/Resources/assets/icon-picker/icon-picker-words.js')
@at('Core/UI/Resources/assets/icon-picker/icon-picker-data.js')
@at('Core/UI/Resources/assets/icon-picker/icon-picker-search.js')
@at('Core/UI/Resources/assets/icon-picker/icon-picker-grid.js')
@at('Core/UI/Resources/assets/icon-picker/icon-picker-preview.js')
@at('Core/UI/Resources/assets/icon-picker/icon-picker.js')
@endonce
