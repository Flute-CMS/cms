@php
    /**
     * Steps check themselves from real data (SetupChecklist). Refreshed on every htmx swap from the page's <template data-setup-dock-next>.
     *
     * @var array{steps: list<array>, done: int, total: int, percent: int, next: ?array}|null $setup
     * @var array{version: string, label: string, key: string, notes: string, center: string}|null $update
     */
    $update ??= null;
    $complete = $setup !== null && $setup['next'] === null;
    $pillLabel = $setup === null ? '' : ($complete
        ? __('admin-onboarding.setup.done_title')
        : __('admin-onboarding.setup.pill', ['percent' => $setup['percent']]));
@endphp
<div class="flute-navdock" data-setup-dock @if ($setup === null && $update === null) hidden @endif
    data-seen-url="{{ url('/admin/onboarding/seen') }}" data-hide-url="{{ url('/admin/onboarding/setup/hide') }}"
    data-hide-confirm="{{ __('admin-onboarding.setup.hide_confirm') }}" data-hidden-toast="{{ __('admin-onboarding.setup.hidden') }}">
    @if ($update)
        <section class="flute-navupdate" data-update-card="{{ $update['key'] }}" aria-labelledby="flute-navupdate-title">
            <span class="flute-onb-bg" data-onb-shader="godRays" aria-hidden="true"></span>
            <p class="flute-navupdate__eyebrow">{{ __('admin-onboarding.update.eyebrow') }}</p>
            <p class="flute-navupdate__version" id="flute-navupdate-title">Flute {{ $update['label'] }}</p>
            <div class="flute-navupdate__actions">
                <a class="flute-navupdate__btn" href="{{ $update['notes'] }}">{{ __('admin-onboarding.update.notes') }}</a>
                <a class="flute-navupdate__btn is-primary" href="{{ $update['center'] }}">{{ __('admin-onboarding.update.install') }}</a>
            </div>
            <button type="button" class="flute-navupdate__close" data-update-dismiss aria-label="{{ __('admin-onboarding.update.dismiss') }}">
                <x-icon path="sl.linear.close-circle" />
            </button>
        </section>
    @endif
    @if ($setup !== null)
        <div class="flute-setup @if ($complete) is-complete @endif">
            <button type="button" class="flute-setup__pill" data-setup-toggle aria-expanded="false" aria-controls="flute-setup-panel"
                aria-label="{{ $complete ? $pillLabel : $pillLabel . ' — ' . __('admin-onboarding.setup.next', ['step' => __($setup['next']['title'])]) }}">
                <span class="flute-setup__ring" style="--p: {{ $setup['percent'] }}" aria-hidden="true">
                    @if ($complete)<x-icon path="sl.linear.check-read" />@endif
                </span>
                <span class="flute-setup__pill-text">
                    <b>{{ $pillLabel }}</b>
                    @unless ($complete)
                        <span>{{ __('admin-onboarding.setup.next', ['step' => __($setup['next']['title'])]) }}</span>
                    @endunless
                </span>
            </button>

            <div class="flute-setup__panel" id="flute-setup-panel" popover="manual" role="dialog" aria-labelledby="flute-setup-title">
                <header class="flute-setup__head">
                    <h2 class="flute-setup__title" id="flute-setup-title">
                        {{ $complete ? __('admin-onboarding.setup.done_title') : __('admin-onboarding.setup.title') }}
                    </h2>
                    <span class="flute-setup__count">{{ __('admin-onboarding.setup.progress', ['done' => $setup['done'], 'total' => $setup['total']]) }}</span>
                    <button type="button" class="flute-setup__icon" data-setup-toggle aria-label="{{ __('admin-onboarding.setup.collapse') }}">
                        <x-icon path="sl.linear.alt-arrow-down" />
                    </button>
                </header>
                <div class="flute-setup__bar" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $setup['total'] }}"
                    aria-valuenow="{{ $setup['done'] }}" aria-label="{{ __('admin-onboarding.setup.title') }}">
                    <span style="--fill: {{ $setup['percent'] }}%"></span>
                </div>

                @if ($complete)
                    <p class="flute-setup__done">{{ __('admin-onboarding.setup.done_text') }}</p>
                    <div class="flute-setup__foot">
                        <a class="flute-setup__link" href="{{ \Flute\Admin\UI\Onboarding\Docs::url('start/first-steps') }}" target="_blank" rel="noopener">
                            {{ __('admin-onboarding.tutorials.all') }} <x-icon path="sl.linear.arrow-right-up" />
                        </a>
                        <button type="button" class="flute-setup__btn is-primary" data-setup-done>{{ __('admin-onboarding.setup.done_close') }}</button>
                    </div>
                @else
                    <ol class="flute-setup__steps">
                        @foreach ($setup['steps'] as $step)
                            <li class="flute-setup__step @if ($step['done']) is-done @endif">
                                <details name="flute-setup" @if ($setup['next']['key'] === $step['key']) open @endif>
                                    <summary>
                                        <span class="flute-setup__check" aria-hidden="true">
                                            @if ($step['done'])<x-icon path="sl.linear.check-read" />@endif
                                        </span>
                                        <span class="flute-setup__step-title">{{ __($step['title']) }}</span>
                                        @if ($step['done'])
                                            <span class="flute-setup__sr">{{ __('admin-home.setup.done') }}</span>
                                        @endif
                                    </summary>
                                    <div class="flute-setup__step-body">
                                        <p>{{ __($step['desc']) }}</p>
                                        @unless ($step['done'])
                                            <div class="flute-setup__step-actions">
                                                @if ($step['surface'])
                                                    <button type="button" class="flute-setup__btn is-primary" data-flute-surface-open="{{ $step['surface'] }}"
                                                        data-surface-params='{"type":"modal"}'>{{ __('admin-home.setup.start') }}</button>
                                                @else
                                                    <a class="flute-setup__btn is-primary" href="{{ $step['href'] }}" @if (str_contains($step['href'], '/admin')) hx-get="{{ $step['href'] }}" hx-target="#screen-container" hx-swap="outerHTML show:window:top" hx-push-url="true" @endif>{{ __('admin-home.setup.start') }}</a>
                                                @endif
                                                @if ($step['docs'])
                                                    <a class="flute-setup__link" href="{{ $step['docs'] }}" target="_blank" rel="noopener">
                                                        {{ __('admin-onboarding.setup.learn_more') }} <x-icon path="sl.linear.arrow-right-up" />
                                                    </a>
                                                @endif
                                                <button type="button" class="flute-setup__link" data-setup-skip="{{ $step['key'] }}"
                                                    aria-label="{{ __('admin-onboarding.setup.skip_label', ['step' => __($step['title'])]) }}">{{ __('admin-onboarding.skip') }}</button>
                                                <span class="flute-setup__minutes">{{ __('admin-home.setup.minutes', ['n' => $step['minutes']]) }}</span>
                                            </div>
                                        @endunless
                                    </div>
                                </details>
                            </li>
                        @endforeach
                    </ol>
                    <div class="flute-setup__foot">
                        <button type="button" class="flute-setup__btn" data-setup-hide>{{ __('admin-onboarding.setup.hide') }}</button>
                    </div>
                @endif
            </div>
        </div>
    @endif
</div>
