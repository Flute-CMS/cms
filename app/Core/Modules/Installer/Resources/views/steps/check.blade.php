<section class="step" data-step="check">
    @if ($check['ok'])
        <h1>{{ __('install.check.advice_title') }}</h1>
        <p class="lead" id="check-lead">{{ __('install.check.advice_lead') }}</p>
    @else
        <h1>{{ __('install.check.title') }}</h1>
        <p class="lead" id="check-lead">{{ __('install.check.lead', ['passed' => $check['passed'], 'total' => $check['total']]) }}</p>
    @endif

    <div id="check-problems">
        @foreach ($check['problems'] as $row)
            <div class="problem">
                <b><x-icon path="sl.linear.danger-circle" />{{ $row['title'] }}</b>
                <p>{{ $row['text'] }}</p>
                @if (($row['fix'] ?? '') !== '')
                    <div class="codebox"><code>{{ $row['fix'] }}</code><button type="button" data-copy title="{{ __('install.common.copy') }}"><x-icon path="sl.linear.copy" /></button></div>
                @endif
            </div>
        @endforeach
    </div>

    @if ($check['advice'] !== [])
        <div class="advice">
            @unless ($check['ok'])
                <p class="advice__over">{{ __('install.check.advice_more') }}</p>
            @endunless
            @foreach ($check['advice'] as $row)
                <div class="problem problem--advice">
                    <b><x-icon path="sl.linear.lightbulb" />{{ $row['title'] }}</b>
                    <p>{{ $row['text'] }}</p>
                    @if ($row['fix'] !== '')
                        <div class="codebox"><code>{{ $row['fix'] }}</code><button type="button" data-copy title="{{ __('install.common.copy') }}"><x-icon path="sl.linear.copy" /></button></div>
                    @endif
                </div>
            @endforeach
            <p class="advice__later">{{ __('install.check.advice_later') }}</p>
        </div>
    @endif

    <div class="actions actions--first" id="check-offer-row" hidden><button class="btn" type="button" id="check-offer"></button></div>
    @include('installer::steps.connect', ['at' => 'check'])

    <p class="state" id="check-state" hidden></p>
    <div class="actions">
        <button class="btn btn--quiet" type="button" data-goto="host">{{ __('install.common.back') }}</button>
        @if ($check['ok'])
            <button class="btn btn--quiet" type="button" data-recheck><x-icon path="sl.linear.refresh" />{{ __('install.check.again') }}</button>
            <button class="btn" type="button" id="check-next" data-next>{{ __('install.common.next') }}<x-icon path="sl.linear.arrow-right" /></button>
        @else
            <button class="btn" type="button" data-recheck><x-icon path="sl.linear.refresh" />{{ __('install.check.again') }}</button>
        @endif
    </div>
</section>
