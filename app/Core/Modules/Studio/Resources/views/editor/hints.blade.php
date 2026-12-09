{{-- Hints, help menu, first run, empty page, first-page checklist and the narrow-screen notice; the scripts are studio-hints*.js. --}}
@php($_hintState = \Flute\Core\Modules\Studio\Onboarding\HintState::of(user()->getCurrentUser()))
<script type="application/json" data-studio-hints>{!! json_encode($_hintState === [] ? new \stdClass() : $_hintState) !!}</script>

<template data-studio-hint-tpl>
    <div class="studio-hint" popover="manual" role="dialog" data-studio-hint-surface>
        <div class="studio-hint__demo" data-studio-hint-demo hidden></div>
        <p class="studio-hint__text" data-studio-hint-text></p>
        <div class="studio-hint__foot">
            <x-button type="ghost" size="sm" htmlType="button" data-studio-hint-replay hidden>
                <x-icon path="sl.linear.restart" /><span>{{ __('studio-editor.hints.replay') }}</span>
            </x-button>
            <x-button type="secondary" size="sm" htmlType="button" data-studio-hint-ok>{{ __('studio-editor.hints.ok') }}</x-button>
        </div>
        <x-button type="ghost" size="sm" iconOnly htmlType="button" class="studio-hint__close" data-studio-hint-close aria-label="{{ __('studio-editor.common.close') }}">
            <x-icon path="tb.outline.x" />
        </x-button>
    </div>
</template>

<div class="studio-popover studio-menu studio-help" id="studio-help" popover="auto" data-studio-help-menu role="menu" aria-label="{{ __('studio-editor.help.title') }}">
    @foreach ([['start', 'sl.linear.checklist-minimalistic'], ['keys', 'sl.linear.keyboard'], ['again', 'sl.linear.lightbulb-minimalistic']] as [$_item, $_icon])
        <button type="button" class="menu-item menu-item--default" role="menuitem" data-studio-help="{{ $_item }}">
            <x-icon path="{{ $_icon }}" class="menu-item__icon" />
            <span class="menu-item__content"><span data-slot="label">{{ __('studio-editor.help.' . $_item) }}</span></span>
            @if ($_item === 'keys')
                <kbd class="kbd"><span class="kbd__content">?</span></kbd>
            @endif
        </button>
    @endforeach
    <div class="studio-help__switch" data-studio-help-switch></div>
    <div class="separator" role="separator"></div>
    <a class="menu-item menu-item--default" role="menuitem" href="{{ \Flute\Admin\UI\Onboarding\Docs::url('appearance/studio/') }}" target="_blank" rel="noopener">
        <x-icon path="sl.linear.book-2" class="menu-item__icon" />
        <span class="menu-item__content"><span data-slot="label">{{ __('studio-editor.help.docs') }}</span></span>
        <x-icon path="sl.linear.square-arrow-right-up" class="menu-item__icon studio-help__out" />
    </a>
</div>

<dialog class="modal__dialog studio-dialog studio-keysheet" data-studio-keysheet aria-labelledby="studio-keysheet-title">
    <header class="modal__header studio-dialog__head">
        <h2 class="modal__heading" id="studio-keysheet-title">{{ __('studio-editor.help.keys') }}</h2>
        <x-button type="ghost" size="sm" iconOnly htmlType="button" data-studio-keysheet-close aria-label="{{ __('studio-editor.common.close') }}">
            <x-icon path="tb.outline.x" />
        </x-button>
    </header>
    <div class="modal__body studio-keysheet__body" data-studio-keysheet-body></div>
</dialog>

<section class="studio-card studio-welcome" data-studio-welcome popover="manual" data-studio-hint-surface aria-labelledby="studio-welcome-title">
    <h2 class="studio-card__title" id="studio-welcome-title">{{ __('studio.welcome.title') }}</h2>
    <p class="studio-card__text">{{ __('studio.welcome.text') }}</p>
    <div class="studio-card__actions">
        <x-button type="accent" size="sm" htmlType="button" data-studio-welcome="ok">{{ __('studio.welcome.ok') }}</x-button>
        <x-button type="ghost" size="sm" htmlType="button" data-studio-welcome="steps">{{ __('studio.welcome.steps') }}</x-button>
        <x-button type="ghost" size="sm" htmlType="button" data-studio-welcome="tour">{{ __('studio.welcome.tour') }}</x-button>
    </div>
</section>

<section class="studio-card studio-steps" data-studio-steps popover="manual" data-studio-hint-surface aria-labelledby="studio-steps-title">
    <header class="studio-steps__head">
        <button type="button" class="studio-steps__toggle" data-studio-steps-toggle aria-expanded="true" aria-controls="studio-steps-list">
            <span class="studio-card__title" id="studio-steps-title">{{ __('studio-editor.help.steps_title') }}</span>
            <span class="studio-steps__count" data-studio-steps-count aria-live="polite"></span>
            <x-icon path="sl.linear.alt-arrow-down" class="studio-steps__chevron" />
        </button>
        <x-button type="ghost" size="sm" iconOnly htmlType="button" data-studio-steps-hide aria-label="{{ __('studio-editor.help.steps_hide') }}" data-tooltip="{{ __('studio-editor.help.steps_hide') }}">
            <x-icon path="tb.outline.x" />
        </x-button>
    </header>
    <span class="studio-steps__bar" aria-hidden="true"><span data-studio-steps-bar></span></span>
    <ol class="studio-steps__list" id="studio-steps-list" data-studio-steps-list>
        @foreach (\Flute\Core\Modules\Studio\Onboarding\HintState::STEPS as $_step)
            <li>
                <button type="button" class="studio-steps__item" data-studio-step="{{ $_step }}">
                    <span class="studio-steps__mark"><x-icon path="sl.linear.unread" /></span>
                    <span>{{ __('studio-editor.help.steps.' . $_step) }}</span>
                </button>
            </li>
        @endforeach
    </ol>
    <p class="studio-steps__done" data-studio-steps-done hidden>{{ __('studio-editor.help.steps_done') }}</p>
</section>

<div class="studio-narrow" data-studio-narrow role="alertdialog" aria-labelledby="studio-narrow-title" aria-describedby="studio-narrow-text">
    <div class="studio-narrow__card">
        <x-icon path="sl.linear.monitor-smartphone" class="studio-narrow__glyph" />
        <h1 class="studio-narrow__title" id="studio-narrow-title">{{ __('studio.narrow.title') }}</h1>
        <p class="studio-narrow__text" id="studio-narrow-text">{{ __('studio.narrow.text') }}</p>
        <x-button type="accent" :href="$boot['urls']['preview']" data-studio-narrow-preview>{{ __('studio.narrow.preview') }}</x-button>
        <x-button type="secondary" htmlType="button" data-studio-narrow-copy data-copied="{{ __('studio.narrow.copied') }}">
            <x-icon path="sl.linear.copy" /><span>{{ __('studio.narrow.copy') }}</span>
        </x-button>
        <a class="studio-narrow__back" href="{{ $boot['urls']['page'] }}">{{ __('studio.narrow.back') }}</a>
    </div>
</div>
