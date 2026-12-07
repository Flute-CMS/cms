@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    /** @var callable $render */
    // Footer social links: flat rows in the footer form, ordered but never nested.
    $items = [];
    $template = null;
    foreach ($component->getChildren() as $child) {
        if ($child->getProp('template')) {
            $template = $child;
        } else {
            $items[] = $child;
        }
    }
@endphp
<section data-deleted="{{ __('admin-structure.messages.deleted') }}" data-undo="{{ __('admin-structure.messages.undo') }}" class="flute-settings-group stree stree--socials" data-structure-socials data-max-levels="1">
    {{-- flute-settings-group + __title: admin-i18n.js docks the form's language switcher into this header row. --}}
    <header class="stree__head flute-settings-group__title">
        <h2 class="stree__title">{{ __('admin-structure.zones.socials.title') }}</h2>
        <p class="stree__hint">{{ __('admin-structure.zones.socials.hint') }}</p>
    </header>

    <div class="stree__list">
        <ul class="stree__branch stree__branch--root">@foreach($items as $item){!! $render($item) !!}@endforeach</ul>
    </div>

    <div class="stree__empty" data-structure-empty @if($items !== []) hidden @endif>
        <p class="stree__empty-title">{{ __('admin-structure.zones.socials.empty') }}</p>
        <p class="stree__empty-text">{{ __('admin-structure.zones.socials.empty_hint') }}</p>
    </div>

    <div class="stree__foot">
        <button type="button" class="flute-ui-button flute-ui-button--secondary flute-ui-button--small" data-structure-add-social>
            <x-icon path="sl.linear.add-circle" />
            <span class="flute-ui-button__label">{{ __('admin-structure.zones.socials.add') }}</span>
        </button>
    </div>

    @if($template)
        <template data-structure-template>{!! $render($template) !!}</template>
    @endif
</section>
