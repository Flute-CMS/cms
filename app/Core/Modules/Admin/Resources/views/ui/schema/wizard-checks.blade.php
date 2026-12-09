@php
    /** @var \Flute\Admin\UI\Schema\Component $component */
    // A wizard test step. With `url` it renders a loading row and the client fetches the results from that url, so slow probes never block the first paint;
    // with `checks` it renders them: each ['label' => .., 'status' => ok|fail|warn|skip, 'detail' => ?string]. `retry` re-runs the checks; `hint` shows only when a check failed and marks the failure as not blocking (the stepper stays neutral).
    $url    = $component->getProp('url');
    $hint   = $component->getProp('hint');
    $checks = (array) $component->getProp('checks', []);
    $retry  = $component->getProp('retry');
    $icons  = [
        'ok' => 'sl.linear.check-circle',
        'fail' => 'sl.linear.close-circle',
        'warn' => 'sl.linear.danger-triangle',
        'skip' => 'sl.linear.minus-circle',
    ];
    $failed = count(array_filter($checks, static fn ($c) => ($c['status'] ?? '') === 'fail'));
@endphp
<div @class(["flute-wizard-checks", "flute-wizard-checks--soft" => is_string($hint) && $hint !== ""]) @if($component->getId()) data-flute-component="{{ $component->getId() }}" @endif>
    @if(is_string($url) && $url !== '')
        <div data-scan-url="{{ $url }}">
            <p class="flute-wizard-checks__row is-running">
                <span class="flute-wizard-checks__icon"><x-icon path="sl.linear.refresh" /></span>
                <span class="flute-wizard-checks__label">{{ __('admin.wizard.checking') }}</span>
            </p>
        </div>
    @else
        <ul class="flute-wizard-checks__list">
            @foreach($checks as $check)
                @php $status = (string) ($check['status'] ?? 'skip'); @endphp
                <li class="flute-wizard-checks__row is-{{ $status }}">
                    <span class="flute-wizard-checks__icon"><x-icon :path="$icons[$status] ?? $icons['skip']" /></span>
                    <span class="flute-wizard-checks__text">
                        <span class="flute-wizard-checks__label">{{ __((string) ($check['label'] ?? '')) }}</span>
                        @if(!empty($check['detail']))
                            <span class="flute-wizard-checks__detail">{{ $check['detail'] }}</span>
                        @endif
                    </span>
                </li>
            @endforeach
        </ul>
        @if(is_string($retry) && $retry !== '')
            <div class="flute-wizard-checks__retry">
                <a class="flute-ui-button flute-ui-button--{{ $failed > 0 ? 'secondary' : 'ghost' }} flute-ui-button--small" href="{{ $retry }}">
                    <x-icon path="sl.linear.refresh" />
                    <span>{{ __('admin.wizard.retry') }}</span>
                </a>
            </div>
        @endif
        @if($failed > 0 && is_string($hint) && $hint !== '')
            <div class="flute-alert flute-alert--info" role="alert">
                <span class="flute-alert__icon"><x-icon path="sl.linear.info-circle" /></span>
                <div class="flute-alert__body"><p class="flute-alert__text">{{ __($hint) }}</p></div>
            </div>
        @endif
    @endif
</div>
