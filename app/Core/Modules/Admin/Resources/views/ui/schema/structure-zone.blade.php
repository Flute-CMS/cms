@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    /** @var callable $render */
    // The <ol>/<li> shape is what structure-drag.js moves; a drop becomes the hidden `tree` value, not a request.
    $zone = (string) $component->getProp('zone', 'nav');
    $items = [];
    $template = null;
    foreach ($component->getChildren() as $child) {
        if ($child->getProp('template')) {
            $template = $child;
        } else {
            $items[] = $child;
        }
    }
    $t = 'admin-structure.zones.' . $zone . '.';
    $chips = [];
    foreach (['new_tab', 'guests', 'logged_in', 'desktop', 'mobile', 'roles', 'no_link'] as $chip) {
        $chips[$chip] = __('admin-structure.chips.' . $chip);
    }
@endphp
<section data-deleted="{{ __('admin-structure.messages.deleted') }}" data-undo="{{ __('admin-structure.messages.undo') }}" class="flute-settings-group stree" data-structure-zone="{{ $zone }}" data-max-levels="{{ (int) $component->getProp('maxLevels', 2) }}" data-chips="{{ json_encode($chips, JSON_UNESCAPED_UNICODE) }}">
    {{-- flute-settings-group + __title: admin-i18n.js docks the form's language switcher into this header row. --}}
    <header class="stree__head flute-settings-group__title">
        <h2 class="stree__title">{{ __($t . 'title') }}</h2>
        <p class="stree__hint">{{ __($t . 'hint') }}</p>
        <button type="button" class="flute-ui-button flute-ui-button--ghost flute-ui-button--small stree__head-add" data-structure-add>
            <x-icon path="sl.linear.add-circle" />
            <span class="flute-ui-button__label">{{ __($t . 'add') }}</span>
        </button>
    </header>

    <div class="stree__list">
        <ol class="stree__branch stree__branch--root">@foreach($items as $item){!! $render($item) !!}@endforeach</ol>
    </div>

    <div class="stree__empty" data-structure-empty @if($items !== []) hidden @endif>
        <p class="stree__empty-title">{{ __($t . 'empty') }}</p>
        <p class="stree__empty-text">{{ __($t . 'empty_hint') }}</p>
    </div>

    <div class="stree__foot">
        <button type="button" class="flute-ui-button flute-ui-button--secondary flute-ui-button--small" data-structure-add>
            <x-icon path="sl.linear.add-circle" />
            <span class="flute-ui-button__label">{{ __($t . 'add') }}</span>
        </button>
        <span class="stree__tip" data-structure-tip @if($items === []) hidden @endif>{{ __('admin-structure.tip') }}</span>
    </div>

    @if($template)
        <template data-structure-template>{!! $render($template) !!}</template>
    @endif

    <datalist id="structure-links">
        @foreach((array) $component->getProp('links', []) as $path => $label)
            <option value="{{ $path }}">{{ $label }}</option>
        @endforeach
    </datalist>
</section>
