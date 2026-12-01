@php
    /**
     * A contextual tip the admin can hide for good (users.onboarding `hint.<key>`, set by shell-onboarding.js).
     * Children are its buttons, as in `alert`.
     *
     * @var \Flute\Admin\UI\Schema\Component $component
     * @var callable $render
     */
    $slug = (string) $component->getProp('key');
    $title = $component->getProp('title');
@endphp
@if(\Flute\Admin\UI\Onboarding\OnboardingState::hintOpen($slug))
    <div class="flute-alert flute-alert--info flute-hint" data-hint="hint.{{ $slug }}">
        <span class="flute-alert__icon"><x-icon :path="$component->getProp('icon', 'sl.linear.lightbulb')" /></span>
        <div class="flute-alert__body">
            @if($title)<p class="flute-alert__title">{{ __($title) }}</p>@endif
            <p class="flute-alert__text">{{ __($component->getProp('text')) }}</p>
        </div>
        <div class="flute-alert__actions">
            @foreach($component->getChildren() as $child)
                {!! $render($child) !!}
            @endforeach
            <button type="button" class="flute-hint__hide" data-hint-hide aria-label="{{ __('def.close') }}" data-tooltip="{{ __('def.close') }}">
                <x-icon path="tb.outline.x" />
            </button>
        </div>
    </div>
@endif
