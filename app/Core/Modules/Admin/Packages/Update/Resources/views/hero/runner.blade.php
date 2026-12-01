@php
    /**
     * The live part is refreshed by update.js from public/update.php, which answers while the site is in maintenance.
     *
     * @var array<string, mixed> $runner FluteUpdateRunner::status()
     * @var string $token
     */
    $phase = (string) $runner['phase'];
    $mode = (string) $runner['mode'] === 'restore' ? 'restore' : 'update';
    $to = (string) ($runner['to'] ?? '');
    $from = (string) ($runner['from'] ?? '');
    $finished = in_array($phase, ['done', 'failed', 'stuck'], true);
    $error = is_array($runner['error'] ?? null) ? $runner['error'] : [];
    $code = (string) ($error['code'] ?? '');
    $known = $code !== '' && __('admin-update.preflight.' . $code) !== 'admin-update.preflight.' . $code;
    $stepKeys = ['check', 'fetch', 'verify', 'extract', 'hashes', 'modified', 'runner', 'dump', 'drain', 'dirs', 'files',
        'trees', 'data', 'seed', 'opcache', 'config', 'site_copies', 'migrations', 'smoke', 'finish'];
    $counted = $runner['done'] !== null && $runner['total'] > 0;
    $percent = $counted ? (int) round(((int) $runner['done']) / $runner['total'] * 100) : 0;
    $labels = [
        'title' => __('admin-update.runner.title_' . $mode, ['version' => ':version']),
        'rollback' => __('admin-update.runner.title_rollback'),
        'stuck' => __('admin-update.runner.title_stuck'),
        'stuck_text' => __('admin-update.runner.stuck_text'),
        'step_of' => __('admin-update.runner.step_of', ['n' => ':n', 'total' => ':total']),
        'eta' => __('admin-update.runner.eta', ['time' => ':time']),
        'minutes' => __('admin-update.runner.minutes', ['n' => ':n']),
        'seconds' => __('admin-update.runner.seconds', ['n' => ':n']),
        'steps' => array_combine($stepKeys, array_map(static fn(string $k): string => __('admin-update.runner.steps.' . $k), $stepKeys)),
        'lost' => __('admin-update.runner.lost'),
    ];
@endphp
@if(!$finished)
    <div
        class="up-runner"
        data-update-runner
        data-phase="{{ $phase }}"
        data-token="{{ $token }}"
        data-endpoint="{{ url('/update.php') }}"
    >
        <script type="application/json" data-update-labels>@json($labels)</script>
        <div class="up-hero__head">
            <p class="up-hero__eyebrow">
                <img class="up-hero__mark" src="@asset('assets/img/logo.svg')" alt="" aria-hidden="true">
                <span data-r="route">{{ $from !== '' ? $from . ' → ' . $to : $to }}</span>
            </p>
            <h2 class="up-hero__title" data-r="title">
                {{ $phase === 'rollback' ? $labels['rollback'] : __('admin-update.runner.title_' . $mode, ['version' => $to]) }}
            </h2>
            <p class="up-hero__meta">
                <span data-r="step">{{ $phase === 'rollback' ? '' : __('admin-update.runner.steps.' . $runner['step']) }}</span>
                <span data-r="count">{{ $counted ? __('admin-update.runner.step_of', ['n' => min((int) $runner['done'] + 1, $runner['total']), 'total' => $runner['total']]) : '' }}</span>
                <span data-r="eta"></span>
            </p>
        </div>

        <div
            class="up-bar"
            @if(!$counted) hidden @endif
            role="progressbar"
            aria-valuemin="0"
            aria-valuemax="100"
            aria-valuenow="{{ $percent }}"
            aria-label="{{ __('admin-update.runner.aria') }}"
        >
            <span class="up-bar__fill" style="--up-progress: {{ $percent / 100 }}"></span>
        </div>

        <p class="up-hero__note" data-r="note">{{ __('admin-update.runner.stay') }}</p>

        <div class="up-hero__cli" data-r="retry" hidden>
            <x-copy-value value="php flute update:core --retry-rollback" />
        </div>

        <div class="up-hero__actions" data-r="cancel" @if(!in_array($phase, ['prepare', 'backup'], true)) hidden @endif>
            <button
                type="button"
                class="flute-ui-button flute-ui-button--ghost"
                data-flute-action="cancelCoreUpdate"
                data-confirm="{{ __('admin-update.runner.cancel_confirm') }}"
            >
                <span class="flute-ui-button__label">{{ __('admin-update.runner.cancel') }}</span>
            </button>
        </div>
    </div>
@else
    <div class="up-hero__head">
        <p class="up-hero__eyebrow">
            <img class="up-hero__mark" src="@asset('assets/img/logo.svg')" alt="" aria-hidden="true">
            <span>{{ $from !== '' ? $from . ' → ' . $to : $to }}</span>
        </p>
        <h2 class="up-hero__title">
            @if($phase === 'done')
                {{ __('admin-update.runner.done_' . $mode, ['version' => $to]) }}
            @elseif($phase === 'stuck')
                {{ $labels['stuck'] }}
            @elseif($code === 'cancelled')
                {{ __('admin-update.runner.cancelled') }}
            @else
                {{ __('admin-update.runner.failed_' . $mode, ['version' => $to]) }}
            @endif
        </h2>
        <p class="up-hero__status">
            @if($phase === 'done')
                <span class="flute-dot flute-dot--success" aria-hidden="true"></span>
                {{ __('admin-update.runner.done_text') }}
            @elseif($phase === 'stuck')
                <span class="flute-dot flute-dot--danger" aria-hidden="true"></span>
                {{ $labels['stuck_text'] }}
            @elseif($code !== 'cancelled')
                <span class="flute-dot flute-dot--danger" aria-hidden="true"></span>
                {{ $known ? __('admin-update.preflight.' . $code) : __('admin-update.runner.failed_text', ['version' => $from]) }}
            @endif
        </p>
    </div>

    @if($phase === 'stuck')
        <div class="up-hero__cli">
            <x-copy-value value="php flute update:core --retry-rollback" />
        </div>
    @endif

    @if($phase !== 'done' && $code !== 'cancelled' && !$known)
        <details class="up-hero__details">
            <summary>{{ __('admin-update.runner.details') }}</summary>
            <ul class="up-log">
                <li><code>{{ trim(($error['phase'] ?? '') . ':' . ($error['step'] ?? ''), ':') }} {{ $code }}</code> {{ $error['message'] ?? '' }}</li>
                @foreach(array_slice($runner['log'], -8) as $entry)
                    <li><code>{{ ($entry['phase'] ?? '') . ':' . ($entry['step'] ?? '') }} {{ $entry['code'] ?? '' }}</code> {{ $entry['message'] ?? '' }}</li>
                @endforeach
            </ul>
        </details>
    @endif

    <div class="up-hero__actions">
        @if($phase === 'failed' && $mode === 'update' && $code !== 'cancelled')
            <button
                type="button"
                class="flute-ui-button flute-ui-button--primary"
                data-flute-action="startCoreUpdate"
                data-confirm="{{ __('admin-update.hero.confirm', ['version' => $to]) }}"
                data-confirm-tone="primary"
            >
                <span class="flute-ui-button__label">{{ __('admin-update.runner.retry') }}</span>
            </button>
        @endif
        <button
            type="button"
            class="flute-ui-button flute-ui-button--{{ $phase === 'done' ? 'primary' : 'ghost' }}"
            data-flute-action="dismissUpdateResult"
        >
            <span class="flute-ui-button__label">{{ __($phase === 'done' ? 'admin-update.runner.ok' : 'admin-update.runner.hide') }}</span>
        </button>
    </div>
@endif
