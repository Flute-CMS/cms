@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    // Big "how do you want to do this" cards of a wizard's first step. Each
    // choice: ['href' => .., 'title' => .., 'desc' => ?, 'icon' => ?, 'logoView' => ?, 'badge' => ?]
    // (`logoView` = a Blade view name rendering a brand logo, wins over `icon`).
    // `title` prop = optional section caption above the grid.
    $caption = $component->getProp('title');
    // A choice is a plain link to the next step — no form, no Continue button.
    $choices = (array) $component->getProp('choices', []);
@endphp
@if($caption)
    <p class="flute-wizard-choices__caption">{{ __((string) $caption) }}</p>
@endif
<div class="flute-wizard-choices" @if($component->getId()) data-flute-component="{{ $component->getId() }}" @endif>
    @foreach($choices as $choice)
        <a @class(['flute-wizard-choice', 'flute-wizard-choice--logo' => !empty($choice['logoView'])]) href="{{ $choice['href'] ?? '#' }}">
            @if(!empty($choice['logoView']))
                <span class="flute-wizard-choice__glyph">@include($choice['logoView'])</span>
            @endif
            <span class="flute-wizard-choice__title">
                @if(empty($choice['logoView']) && !empty($choice['icon']))
                    <span class="flute-wizard-choice__ic" aria-hidden="true"><x-icon :path="$choice['icon']" /></span>
                @endif
                {{ __((string) ($choice['title'] ?? '')) }}
                @if(!empty($choice['badge']))
                    <span class="flute-badge flute-badge--muted">{{ __((string) $choice['badge']) }}</span>
                @endif
            </span>
            @if(!empty($choice['desc']))
                <span class="flute-wizard-choice__desc">{{ __((string) $choice['desc']) }}</span>
            @endif
            @if(!empty($choice['logoView']))
                <x-icon path="sl.linear.alt-arrow-right" class="flute-wizard-choice__go" />
            @endif
        </a>
    @endforeach
</div>
