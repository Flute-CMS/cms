@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    /** @var callable $render */
    $id          = $component->getId();
    $title       = $component->getProp('title');
    $description = $component->getProp('description');
    $icon        = $component->getProp('icon');
    $class       = $component->getProp('class');
    $badge       = $component->getProp('badge');
    // Quiet "…" of the card's secondary and destructive actions (<x-admin::more-menu> items).
    $menu        = (array) $component->getProp('menu', []);
    // One client-only item needs no dropdown: it is the button itself.
    $lone        = count($menu) === 1 && !empty($menu[0]['data']) && empty($menu[0]['danger']) ? $menu[0] : null;
@endphp
<div class="flute-ui-card @if($class) {{ $class }} @endif" @if($id) data-flute-component="{{ $id }}" @endif>
    @if($title || $menu !== [])
        <div class="flute-ui-card__header">
            @if($icon)
                <x-icon :path="$icon" />
            @endif
            @if($title)<h3 class="flute-ui-card__title">{{ __($title) }}</h3>@endif
            @if($badge)<span class="flute-badge flute-badge--muted">{{ __($badge) }}</span>@endif
            @if($lone)
                <div class="flute-ui-card__menu">
                    <button type="button" class="flute-table__row-action" aria-label="{{ __($lone['label']) }}" data-tooltip="{{ __($lone['label']) }}"
                        @foreach($lone['data'] as $dataKey => $dataValue) data-{{ $dataKey }}="{{ $dataValue }}" @endforeach>
                        <x-icon :path="$lone['icon'] ?? 'sl.linear.menu-dots'" />
                    </button>
                </div>
            @elseif($menu !== [])
                <div class="flute-ui-card__menu"><x-admin::more-menu :items="$menu" quiet :name="$title ? __($title) : null" /></div>
            @endif
        </div>
    @endif
    @if($description)
        <p class="flute-ui-card__desc">{{ __($description) }}</p>
    @endif
    <div class="flute-ui-card__body">
        @foreach($component->getChildren() as $child)
            {!! $render($child) !!}
        @endforeach
    </div>
</div>
