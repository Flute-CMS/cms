@php
    /**
     * @var string $audience @var int $count @var list<array{name: string, icon: string}> $channels
     * @var string $title @var string $content @var string $icon @var string $url @var string $back
     * @var string $at @var int $rate @var bool $cronOff @var array<string, string> $sample
     */
    $fill = static fn(string $text): string => \Flute\Admin\Packages\NotificationTemplates\Support\BroadcastVariables::fill($text, $sample);
    $people = trans_choice('admin-notifications.wizard.review.people', $count, ['count' => $count]);
@endphp
<div class="broadcast-review">
    <dl class="broadcast-review__facts">
        <div>
            <dt>{{ __('admin-notifications.wizard.steps.audience') }}</dt>
            <dd>{{ $audience }} · <strong>{{ $people }}</strong></dd>
        </div>
        <div>
            <dt>{{ __('admin-notifications.wizard.steps.channels') }}</dt>
            <dd class="broadcast-review__chips">
                @foreach($channels as $channel)
                    <span class="flute-badge flute-badge--muted"><x-icon :path="$channel['icon']" />{{ $channel['name'] }}</span>
                @endforeach
            </dd>
        </div>
        <div>
            <dt>{{ __('admin-notifications.wizard.message.when') }}</dt>
            <dd>{{ $at !== '' ? __('admin-notifications.wizard.review.at', ['at' => $at]) : __('admin-notifications.wizard.message.now') }}
                · {{ $rate > 0 ? __('admin-notifications.wizard.review.rate', ['rate' => $rate]) : __('admin-notifications.wizard.review.no_rate') }}</dd>
        </div>
        @if($url !== '')
            <div>
                <dt>{{ __('admin-notifications.wizard.message.link') }}</dt>
                <dd>{{ $url }}</dd>
            </div>
        @endif
    </dl>

    <p class="broadcast-review__caption">{{ __('admin-notifications.preview.title') }}</p>
    @include('admin-emails::partials.notif-preview', ['title' => $fill($title), 'content' => $fill($content), 'icon' => $icon])

    @if($cronOff)
        <p class="broadcast-note broadcast-note--warn">
            <x-icon path="sl.linear.danger-triangle" />
            <span>{{ __('admin-notifications.wizard.review.cron_off') }}</span>
            <a href="{{ url('/admin/diagnostics/scheduler') }}">{{ __('admin-notifications.wizard.review.cron_setup') }}</a>
        </p>
    @endif

    @if($count === 0)
        <p class="broadcast-note broadcast-note--warn">
            <x-icon path="sl.linear.danger-triangle" />
            <span>{{ __('admin-notifications.broadcast.no_recipients') }}</span>
        </p>
    @endif

    <div data-flute-component="broadcast-test-result"></div>

    <div class="flute-wizard-footer">
        <a class="flute-ui-button flute-ui-button--ghost flute-wizard-footer__back" href="{{ $back }}">
            <x-icon path="sl.linear.arrow-left" />
            <span>{{ __('admin.wizard.back') }}</span>
        </a>
        <div class="flute-wizard-footer__end">
            <button type="button" class="flute-ui-button flute-ui-button--secondary" data-flute-action="sendBroadcastTest">
                <span class="flute-ui-button__label">{{ __('admin-notifications.wizard.review.test') }}</span>
            </button>
            <button type="button" class="flute-ui-button flute-ui-button--primary" data-flute-action="sendBroadcast"
                data-confirm="{{ __('admin-notifications.wizard.review.' . ($at !== '' ? 'confirm_at' : 'confirm'), ['people' => $people, 'at' => $at]) }}"
                @if($count === 0) disabled @endif>
                <span class="flute-ui-button__label">{{ __('admin-notifications.wizard.review.' . ($at !== '' ? 'schedule' : 'send'), ['people' => $people]) }}</span>
            </button>
        </div>
    </div>
</div>
