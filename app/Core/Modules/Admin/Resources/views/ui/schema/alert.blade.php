@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    /** @var callable $render */
    $variant = (string) $component->getProp('variant', 'info'); // info|success|warning|danger
    $title   = $component->getProp('title');
    $text    = $component->getProp('text');
    // Regular weight: the glyph carries the tone, it does not need to shout.
    $icon    = $component->getProp('icon', match ($variant) {
        'success' => 'sl.linear.check-circle',
        'warning' => 'sl.linear.danger-triangle',
        'danger'  => 'sl.linear.danger-square',
        default   => 'sl.linear.info-circle',
    });
@endphp
<div class="flute-alert flute-alert--{{ $variant }}" role="alert" @if($component->getId()) data-flute-component="{{ $component->getId() }}" @endif>
    @if($icon)<span class="flute-alert__icon"><x-icon :path="$icon" /></span>@endif
    <div class="flute-alert__body">
        @if($title)<p class="flute-alert__title">{{ __($title) }}</p>@endif
        @if($text)<p class="flute-alert__text">{{ __($text) }}</p>@endif
    </div>
    {{-- Sibling of the body, not a child: actions wrap under the text on narrow viewports. --}}
    @if(count($component->getChildren()) > 0)
        <div class="flute-alert__actions">
            @foreach($component->getChildren() as $child)
                {!! $render($child) !!}
            @endforeach
        </div>
    @endif
</div>
