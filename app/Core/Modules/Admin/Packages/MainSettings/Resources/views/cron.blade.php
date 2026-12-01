@php
    $cron = \Flute\Admin\Packages\MainSettings\Support\CronCommand::build();
@endphp

<section class="flute-keyrow" id="settings-cron" aria-labelledby="cron-keyrow-title">
    <div class="flute-keyrow__body">
        <h3 class="flute-keyrow__title" id="cron-keyrow-title">{{ __('admin-main-settings.labels.cron_command') }}</h3>
        <p class="flute-keyrow__meta">{{ __('admin-main-settings.popovers.cron_command') }}</p>
        <pre class="flute-keyrow__code">{{ $cron['line'] }}</pre>
        @if (!$cron['reliable'])
            <p class="flute-keyrow__meta">
                {{ __('admin-main-settings.messages.cron_cli_warning_text') }}
                {{ __('admin-main-settings.messages.cron_cli_warning_current_label') }} <code>{{ $cron['php'] }}</code>
            </p>
        @endif
    </div>
</section>
