@props(['name' => 'tabs', 'variant' => null, 'orientation' => 'horizontal', 'scrollable' => true, 'scrollPrevLabel' => null, 'scrollNextLabel' => null, 'prefetch' => null])
@php
    $name = preg_replace('/[^\w-]/', '_', (string) $name);
    $orientation = $orientation === 'vertical' ? 'vertical' : 'horizontal';
    $scrollable = filter_var($scrollable, FILTER_VALIDATE_BOOLEAN);
    if ($scrollable) {
        $scrollPrevLabel ??= __('def.previous');
        $scrollNextLabel ??= __('def.next');
    }
    $variantClass = match ($variant) {
        'underline', 'secondary' => 'tabs--secondary',
        'segment', 'pills' => 'tabs--segment',
        default => '',
    };
    // Scrolling makes the scroller a scroll-shadow: controls.js stamps [data-*-scroll]
    // on it from native scroll, and that is what vendor CSS keys the chevrons on.
    $scrollerClass = 'tabs__list-container__scroller' . ($scrollable
        ? ' scroll-shadow scroll-shadow--' . $orientation . ' scroll-shadow--fade scroll-shadow--hide-scrollbar'
        : '');
    $prefetch = in_array($prefetch, ['idle', 'hover'], true) ? $prefetch : null;
    $chevrons = $orientation === 'vertical'
        ? ['sl.linear.alt-arrow-up', 'sl.linear.alt-arrow-down']
        : ['sl.linear.alt-arrow-left', 'sl.linear.alt-arrow-right'];
@endphp
<div {{ $attributes->except('aria-label')->merge(['class' => trim('tabs ' . $variantClass)]) }} data-ui-tabs="{{ $name }}" data-tabs-variant="{{ $variant ?: 'segment' }}" data-tabs-id="tab__{{ $name }}" data-orientation="{{ $orientation }}" data-tabs-loading-label="{{ __('def.loading') }}" @if($prefetch) data-tabs-prefetch="{{ $prefetch }}" @endif @if ($attributes->get('hx-push-url') === 'true' && !$attributes->has('hx-disinherit')) hx-disinherit="hx-push-url" @endif>
    {{ $before ?? '' }}
    <div class="tabs__list-container">
        @if($scrollable)<button type="button" class="tabs__list-container__scroll-prev" data-tabs-scroll="prev" aria-label="{{ $scrollPrevLabel }}"><x-icon :path="$chevrons[0]" aria-hidden="true" /></button>@endif
        <div class="{{ $scrollerClass }}" data-orientation="{{ $orientation }}">
            <div class="tabs__list" role="tablist" aria-label="{{ $attributes->get('aria-label', $name) }}" data-orientation="{{ $orientation }}">
                <span class="tabs__indicator" data-tabs-indicator aria-hidden="true" hidden></span>
                {{ $headings ?? '' }}
            </div>
        </div>
        @if($scrollable)<button type="button" class="tabs__list-container__scroll-next" data-tabs-scroll="next" aria-label="{{ $scrollNextLabel }}"><x-icon :path="$chevrons[1]" aria-hidden="true" /></button>@endif
    </div>
    {{ $slot }}
</div>
