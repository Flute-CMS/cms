@php
    /**
     * Status block for a server that cannot be played on; each check shows its own live result.
     *
     * @var \Flute\Core\Database\Entities\Server $server
     * @var string $kind disabled|offline
     * @var list<array{status: string, text: string, do: ?array{label: string, href: ?string, action: ?string}}> $checks
     * @var ?string $checked "12 s ago"
     */
    $icons = [
        'ok' => 'sl.linear.check-circle',
        'fail' => 'sl.linear.close-circle',
        'warn' => 'sl.linear.danger-triangle',
        'skip' => 'sl.linear.minus-circle',
    ];
@endphp
<section class="sv-notice sv-notice--{{ $kind }}" role="status">
    <header class="sv-notice__head">
        <span class="flute-dot flute-dot--{{ $kind === 'offline' ? 'danger' : 'muted' }}" aria-hidden="true"></span>
        <p class="sv-notice__title">{{ __('admin-server.page.' . $kind . '_title') }}</p>
        @if($kind === 'offline' && !empty($checked))
            <span class="sv-notice__meta">{{ __('admin-server.page.check.checked', ['%ago%' => $checked]) }}</span>
        @endif
        @if($kind === 'disabled')
            <button type="button" class="flute-ui-button flute-ui-button--secondary flute-ui-button--small sv-notice__end" data-flute-action="toggleServer" data-row-id="{{ $server->id }}">
                <span>{{ __('admin-server.page.enable') }}</span>
            </button>
        @elseif(ai()->assistant())
            <button type="button" class="flute-ui-button flute-ui-button--ghost flute-ui-button--small sv-notice__end"
                data-ai-ask="{{ json_encode(['kind' => 'server', 'id' => (string) $server->id, 'label' => (string) $server->name], JSON_UNESCAPED_UNICODE) }}">
                <span>{{ __('admin.shell.ai.ask_about') }}</span>
            </button>
        @endif
    </header>
    @if($kind === 'disabled')
        <p class="sv-notice__text">{{ __('admin-server.page.disabled_text') }}</p>
    @endif
    @if($checks !== [])
        <ul class="sv-notice__checks">
            @foreach($checks as $check)
                <li class="sv-check is-{{ $check['status'] }}">
                    <x-icon :path="$icons[$check['status']] ?? $icons['skip']" class="sv-check__icon" />
                    <span class="sv-check__text">{{ $check['text'] }}</span>
                    @if($check['do'])
                        @if($check['do']['action'])
                            <button type="button" class="flute-ui-button flute-ui-button--secondary flute-ui-button--small" data-flute-action="{{ $check['do']['action'] }}" data-row-id="{{ $server->id }}">
                                <span>{{ __($check['do']['label']) }}</span>
                            </button>
                        @elseif($check['do']['href'])
                            <a class="flute-ui-button flute-ui-button--secondary flute-ui-button--small" href="{{ $check['do']['href'] }}">
                                <span>{{ __($check['do']['label']) }}</span>
                            </a>
                        @endif
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</section>
