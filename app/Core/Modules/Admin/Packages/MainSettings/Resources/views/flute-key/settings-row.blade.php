@php
    use Flute\Admin\Packages\MainSettings\Support\PlatformStatus;
    use Flute\Admin\Packages\MainSettings\Surfaces\FluteKeySurface;
    use Flute\Core\Ai\AiFailure;
    use Flute\Core\Platform\AiState;
    use Flute\Core\Platform\Security\EntitlementState;

    $result ??= null;
    $status = PlatformStatus::read();
    $key = (string) config('app.flute_key', '');
    // Only the tail is ever printed, and only for a key long enough that the tail gives nothing away.
    $masked = $key === '' ? null : '•••• ' . (mb_strlen($key) >= 12 ? mb_substr($key, -4) : '••••');
    $modal = json_encode(['type' => 'modal']);
    $t = static fn(string $k, array $r = []): string => __('admin-main-settings.platform.' . $k, $r);
    $day = static fn(DateTimeImmutable $d): string => carbon($d)->translatedFormat('j F Y');
    $ago = static fn(DateTimeImmutable $d): string => carbon($d)->diffForHumans();
    [$pill, $pillClass] = match (true) {
        $status->revoked => [$t('state_revoked'), 'is-bad'],
        !$status->connected => [__('admin-main-settings.flute_key.state_off'), ''],
        $status->state === EntitlementState::Grace => [$t('state_grace'), 'is-warn'],
        $status->state === EntitlementState::Expired => [$t('state_expired'), 'is-bad'],
        default => [__('admin-main-settings.flute_key.state_on'), 'is-on'],
    };
    $errorKey = $status->errorKey();
    $ai = $status->connected ? $status->ai : null;
    [$aiNote, $aiTone] = match ($ai?->state) {
        AiState::Warn => [$t('ai_warn'), 'is-warn'],
        AiState::Exhausted => [AiFailure::notice(AiFailure::PAUSED), 'is-bad'],
        AiState::Unavailable => [AiFailure::notice(AiFailure::UNAVAILABLE), 'is-warn'],
        AiState::Frozen => [AiFailure::notice(AiFailure::FROZEN), 'is-bad'],
        AiState::SubscriptionRequired => [AiFailure::notice(AiFailure::PLAN), ''],
        default => [null, ''],
    };
    $aiBuy = $ai !== null && in_array($ai->state, [AiState::Warn, AiState::Exhausted], true);
    $aiPlanOnly = $ai?->state === AiState::SubscriptionRequired;
@endphp
<section class="flute-keyrow flute-keyrow--stack" id="settings-flute-key" data-flute-component="settings-flute-key" aria-labelledby="flute-keyrow-title">
    <div class="flute-keyrow__main">
        <div class="flute-keyrow__body">
            <h3 class="flute-keyrow__title" id="flute-keyrow-title">
                Flute
                <span class="flute-keyrow__state {{ $pillClass }}">{{ $pill }}</span>
            </h3>
            <p class="flute-keyrow__meta">
                @if($status->connected || $status->revoked)
                    <span>{{ $status->domain }}</span>
                    @if($status->plan)
                        <span aria-hidden="true">·</span>
                        <span>{{ $t('plan', ['plan' => ucfirst($status->plan)]) }}</span>
                    @endif
                    @if($masked && !$status->revoked)
                        <span aria-hidden="true">·</span>
                        <span class="flute-keyrow__mask">{{ $masked }}</span>
                    @endif
                @else
                    {{ __('admin-main-settings.flute_key.banner_text') }}
                @endif
            </p>
            @if($result !== null)
                <p class="flute-keyrow__result {{ $result['ok'] ? 'is-ok' : 'is-bad' }}" role="status">{{ $result['text'] }}</p>
            @endif
        </div>
        <div class="flute-keyrow__actions">
            @if($status->connected)
                <button type="button" class="flute-ui-button flute-ui-button--ghost" data-flute-action="checkPlatform">
                    <span class="flute-ui-button__label">{{ $t('check') }}</span>
                </button>
                <button type="button" class="flute-ui-button flute-ui-button--ghost"
                    data-flute-surface-open="{{ FluteKeySurface::ID }}" data-surface-params='{{ json_encode(['type' => 'modal', 'mode' => 'disconnect']) }}'>
                    <span class="flute-ui-button__label">{{ __('admin-main-settings.flute_key.disconnect') }}</span>
                </button>
            @else
                <button type="button" class="flute-ui-button flute-ui-button--ghost"
                    data-flute-surface-open="{{ FluteKeySurface::ID }}" data-surface-params='{{ $modal }}'>
                    <span class="flute-ui-button__label">{{ $t('use_key') }}</span>
                </button>
                <a class="flute-ui-button flute-ui-button--primary" href="{{ url('/admin/platform/connect') }}" hx-boost="false">
                    <span class="flute-ui-button__label">{{ $t($status->revoked ? 'reconnect' : 'connect') }}</span>
                </a>
            @endif
        </div>
    </div>

    @if($status->revoked)
        <p class="flute-keyrow__note is-bad" role="alert">{{ $t('revoked_text') }}</p>
    @elseif($status->connected && $status->state === EntitlementState::Grace && $status->graceUntil)
        <p class="flute-keyrow__note is-warn" role="status">{{ $t('grace_text', ['date' => $day($status->graceUntil)]) }}</p>
    @elseif($status->connected && $status->state === EntitlementState::Expired)
        <p class="flute-keyrow__note is-bad" role="status">{{ $t('expired_text') }}</p>
    @endif

    @if($status->connected)
        <dl class="flute-keyrow__facts">
            <div>
                <dt>{{ $t('last_sync') }}</dt>
                <dd>{{ $status->lastSyncAt ? $ago($status->lastSyncAt) : $t('never') }}</dd>
            </div>
            <div>
                <dt>{{ $t('next_sync') }}</dt>
                <dd>{{ $status->nextSyncAt && $status->nextSyncAt > new DateTimeImmutable() ? $ago($status->nextSyncAt) : $t('next_soon') }}</dd>
            </div>
            <div>
                <dt>{{ $t('signed_until') }}</dt>
                <dd>{{ $status->expiresAt ? $day($status->expiresAt) : $t('not_signed') }}</dd>
            </div>
            @if($errorKey)
                <div>
                    <dt>{{ $t('last_error') }}</dt>
                    <dd class="is-bad">{{ __($errorKey) }}</dd>
                </div>
            @endif
        </dl>
    @endif

    @if($ai)
        <div class="flute-keyrow__ai">
            <div class="flute-keyrow__ai-head">
                <span>{{ $t('ai_title') }}</span>
                @unless($aiPlanOnly)
                    <span>
                        {{ $t('ai_used', ['pct' => (int) floor($ai->usedPct)]) }}@if($ai->resetsAt) · {{ $t('ai_resets', ['date' => $day($ai->resetsAt)]) }}@endif
                    </span>
                @endunless
            </div>
            @unless($aiPlanOnly)
                <div class="flute-keyrow__meter {{ $aiTone }}" role="meter" aria-label="{{ $t('ai_title') }}"
                    aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ (int) floor($ai->usedPct) }}">
                    <i style="width: {{ $ai->usedPct }}%"></i>
                </div>
            @endunless
            @if($ai->estimate && !$ai->state->blocks())
                <small class="flute-keyrow__ai-hint">{{ $t('ai_estimate', ['pages' => trans_choice('admin-main-settings.platform.ai_pages', (int) $ai->estimate['page_builds']), 'tasks' => trans_choice('admin-main-settings.platform.ai_tasks', (int) $ai->estimate['short_tasks'])]) }}</small>
            @endif
            @if($aiNote)
                <p class="flute-keyrow__note {{ $aiTone }}" role="status">{{ $aiNote }}</p>
            @endif
            @if($aiBuy && ($ai->topupUrl || $ai->planUrl) || $aiPlanOnly && $ai->planUrl)
                <div class="flute-keyrow__ai-actions">
                    @if($aiBuy && $ai->topupUrl)
                        <a class="flute-ui-button flute-ui-button--{{ $ai->state === AiState::Exhausted ? 'primary' : 'ghost' }}" href="{{ $ai->topupUrl }}" target="_blank" rel="noopener">
                            <span class="flute-ui-button__label">{{ __('admin.shell.ai.plan_topup') }}</span>
                        </a>
                    @endif
                    @if($ai->planUrl)
                        <a class="flute-ui-button flute-ui-button--{{ $aiPlanOnly ? 'primary' : 'ghost' }}" href="{{ $ai->planUrl }}" target="_blank" rel="noopener">
                            <span class="flute-ui-button__label">{{ __('admin.shell.ai.plan_change') }}</span>
                        </a>
                    @endif
                </div>
            @endif
        </div>
    @endif
</section>
