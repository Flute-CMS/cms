@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    $setup = $component->getProp('setup');
    $next = is_array($setup) ? $setup['next'] : null;
    $actions = (array) $component->getProp('actions', []);
@endphp
<section class="flute-start" data-flute-component="{{ $component->getId() }}">
    @if ($actions !== [])
        <div class="flute-start__actions" role="group" aria-label="{{ __('admin-home.actions.section') }}">
            @foreach ($actions as $action)
                @if ($action['href'] !== '')
                    <a class="flute-ui-button flute-ui-button--secondary" href="{{ url($action['href']) }}"><x-icon :path="$action['icon']" /><span class="flute-ui-button__label">{{ $action['title'] }}</span></a>
                @elseif (str_starts_with($action['action'], 'surface:'))
                    <button type="button" class="flute-ui-button flute-ui-button--secondary" data-flute-surface-open="{{ substr($action['action'], 8) }}" data-surface-params='{"type":"modal"}'><x-icon :path="$action['icon']" /><span class="flute-ui-button__label">{{ $action['title'] }}</span></button>
                @endif
            @endforeach
        </div>
    @endif
    @if ($next)
        <div class="flute-start__next">
            <span class="flute-setup__ring" style="--p: {{ $setup['percent'] }}" aria-hidden="true"></span>
            <div class="flute-start__text">
                <span class="flute-start__progress">{{ __('admin-onboarding.setup.title') }} · {{ __('admin-onboarding.setup.progress', ['done' => $setup['done'], 'total' => $setup['total']]) }}</span>
                <b class="flute-start__title">{{ __($next['title']) }}</b>
                <span class="flute-start__desc">{{ __($next['desc']) }} {{ __('admin-home.setup.minutes', ['n' => $next['minutes']]) }}</span>
            </div>
            <div class="flute-start__go">
                <button type="button" class="flute-ui-button flute-ui-button--ghost" data-setup-toggle>{{ __('admin-onboarding.setup.all') }}</button>
                @if ($next['surface'])
                    <button type="button" class="flute-ui-button flute-ui-button--primary" data-flute-surface-open="{{ $next['surface'] }}" data-surface-params='{"type":"modal"}'>{{ __('admin-home.setup.start') }}</button>
                @else
                    <a class="flute-ui-button flute-ui-button--primary" href="{{ $next['href'] }}">{{ __('admin-home.setup.start') }}</a>
                @endif
            </div>
        </div>
    @endif
</section>
