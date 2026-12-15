@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    // structure.js redraws it from the zone form on every change, unsaved edits included.
    $zone = (string) $component->getProp('zone', 'nav');
    $brand = (array) $component->getProp('brand', []);
    // The same documents the site footer links to.
    $legal = [];
    foreach (['terms', 'privacy', 'offer', 'rules'] as $doc) {
        if ($doc !== 'offer' || config('lk.oferta_view')) {
            $legal[] = __('legal.titles.' . $doc);
        }
    }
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
    @if($zone === 'foot') data-legal="{{ json_encode($legal, JSON_UNESCAPED_UNICODE) }}" @endif
    data-more="{{ __('admin-structure.preview.more') }}"
    data-untitled="{{ __('admin-structure.preview.untitled') }}"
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
