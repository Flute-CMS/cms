@php
    $title   = (string) $row->getProp('title', '');
    $desc    = (string) $row->getProp('desc', '');
    $href    = (string) $row->getProp('href', '');
    $variant = (string) $row->getProp('variant', 'normal');
    $isLink  = $variant !== 'clear' && $href !== '';
    $tag     = $isLink ? 'a' : 'div';
@endphp
@if($variant === 'clear')
    <div class="flute-attn__clear" @if($row->getId()) data-flute-component="{{ $row->getId() }}" @endif>
        <span class="flute-attn__dot flute-attn__dot--clear" aria-hidden="true"></span>
        <div class="flute-attn__clear-bd">
            <b>{{ __('admin-home.attention.clear_title') }}</b>
            <span>{{ __($title) }}</span>
        </div>
    </div>
@else
    <{{ $tag }}
        class="flute-attn__row flute-attn__row--{{ $variant }} @if($isLink) flute-attn__row--link @endif"
        @if($isLink) href="{{ $href }}" @endif
        @if($row->getId()) data-flute-component="{{ $row->getId() }}" @endif
    >
        <span class="flute-attn__dot" aria-hidden="true"></span>
        <div class="flute-attn__bd">
            <b class="flute-attn__title">{{ __($title) }}</b>
            @if($desc !== '')
                <p class="flute-attn__desc">{{ __($desc) }}</p>
            @endif
        </div>
        @if($isLink)
            <span class="flute-attn__chev" aria-hidden="true">
                <x-icon path="sl.linear.arrow-right" />
            </span>
        @endif
    </{{ $tag }}>
@endif
