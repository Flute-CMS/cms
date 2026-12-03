@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    // structure.js redraws it from the zone form on every change, unsaved edits included.
    $zone = (string) $component->getProp('zone', 'nav');
    $brand = (array) $component->getProp('brand', []);
@endphp
<section
    class="spreview spreview--{{ $zone }}"
    data-flute-component="{{ $component->getId() }}"
    data-structure-preview="{{ $zone }}"
    data-forms="{{ implode(',', (array) $component->getProp('forms', [])) }}"
    data-brand-name="{{ $brand['name'] ?? '' }}"
    data-brand-logo="{{ $brand['logo'] ?? '' }}"
    data-copyright="{{ trim(transConfig('app.copyright')) }}"
    data-description="{{ trim(strip_tags((string) transConfig('app.footer_description'))) }}"
    data-more="{{ __('admin-structure.preview.more') }}"
    data-untitled="{{ __('admin-structure.preview.untitled') }}"
    data-empty="{{ __('admin-structure.zones.' . $zone . '.empty') }}"
>
    <div class="spreview__label">
        <span>{{ __('admin-structure.preview.title') }}</span>
        <span class="spreview__note">{{ __('admin-structure.preview.' . $zone . '_note') }}</span>
    </div>
    <div class="spreview__frame" data-structure-preview-body></div>
</section>
{{-- The editor script in parts; they register into one namespace, so the order they run in does not matter. --}}
@bundle([
    'Core/Modules/Admin/Packages/Structure/Resources/assets/js/structure-tree.js',
    'Core/Modules/Admin/Packages/Structure/Resources/assets/js/structure-drag.js',
    'Core/Modules/Admin/Packages/Structure/Resources/assets/js/structure-preview.js',
    'Core/Modules/Admin/Packages/Structure/Resources/assets/js/structure.js',
], 'js')
