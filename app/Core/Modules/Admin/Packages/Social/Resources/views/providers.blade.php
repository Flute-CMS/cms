@php
    /** @var list<array{key: string, label: string, icon: string, state: string, id: ?int, console: ?string}> $rows */
    /** @var list<array{label: string, icon: string}> $more */
    $more ??= [];
    $chip = [
        'connected' => ['success', 'admin-social.providers.state.connected'],
        'off' => ['muted', 'admin-social.providers.state.off'],
        'needs_key' => ['muted', 'admin-social.providers.state.needs_key'],
        'ready' => ['default', 'admin-social.providers.state.ready'],
        'none' => ['muted', 'admin-social.providers.state.none'],
    ];
@endphp
<div class="flute-providers" data-flute-component="socials-providers">
    @foreach($rows as $row)
        @php
            [$tone, $stateLabel] = $chip[$row['state']] ?? $chip['none'];
            $descKey = 'admin-social.providers.desc.' . strtolower($row['key']);
            $desc = __($descKey) === $descKey
                ? __('admin-social.providers.desc.generic', [':name' => $row['label']])
                : __($descKey);
        @endphp
        <article class="flute-provider flute-provider--{{ $row['state'] }}">
            <div class="flute-provider__head">
                <span class="flute-provider__logo" aria-hidden="true"><x-icon :path="$row['icon']" /></span>
                <b class="flute-provider__name">{{ $row['label'] }}</b>
                <span class="flute-badge flute-badge--{{ $tone }}">{{ __($stateLabel) }}</span>
            </div>
            <p class="flute-provider__desc">{{ $desc }}</p>
            <div class="flute-provider__actions">
                @if($row['state'] === 'ready')
                    <button type="button" class="flute-ui-button flute-ui-button--primary flute-ui-button--small" data-flute-action="enableSteam">
                        <span class="flute-ui-button__label">{{ __('admin-social.providers.turn_on') }}</span>
                    </button>
                @elseif(in_array($row['state'], ['none', 'needs_key'], true))
                    <button
                        type="button"
                        class="flute-ui-button flute-ui-button--secondary flute-ui-button--small"
                        data-flute-action="setupProvider"
                        data-action-params='@json(['driver' => $row['key']])'
                    >
                        <span class="flute-ui-button__label">{{ __('admin-social.providers.connect') }}</span>
                    </button>
                    @if($row['key'] === 'Steam')
                        <a class="flute-ui-button flute-ui-button--ghost flute-ui-button--small" href="{{ \Flute\Admin\UI\Onboarding\Docs::url('users/sign-in#steam') }}" target="_blank" rel="noopener noreferrer">
                            <span class="flute-ui-button__label">{{ __('def.how_to_set_up') }}</span>
                            <x-icon path="sl.linear.square-arrow-right-up" />
                        </a>
                    @endif
                @else
                    @include('admin::ui.cells.toggle', [
                        'value' => $row['state'] === 'connected',
                        'row' => $row,
                        'action' => 'toggleSocial',
                        'onLabel' => 'admin-social.providers.turn_off_named',
                        'offLabel' => 'admin-social.providers.turn_on_named',
                        'labelParams' => [':name' => $row['label']],
                    ])
                    @if($row['id'] !== null)
                        <button type="button" class="flute-ui-button flute-ui-button--secondary flute-ui-button--small" data-flute-action="editSocial" data-row-id="{{ $row['id'] }}">
                            <span class="flute-ui-button__label">{{ __('admin-social.providers.settings') }}</span>
                        </button>
                    @endif
                @endif
                @php
                    $menu = array_values(array_filter([
                        $row['console'] ? ['label' => 'admin-social.providers.console', 'href' => $row['console'], 'external' => true, 'icon' => 'sl.linear.square-arrow-right-up'] : null,
                        $row['id'] !== null && in_array($row['state'], ['none', 'needs_key', 'ready'], true) ? ['label' => 'admin-social.providers.settings', 'action' => 'editSocial', 'rowId' => $row['id'], 'icon' => 'sl.linear.settings'] : null,
                        $row['id'] !== null ? ['label' => 'admin-social.buttons.delete', 'action' => 'deleteSocial', 'rowId' => $row['id'], 'confirm' => 'admin-social.confirms.delete', 'danger' => true, 'icon' => 'sl.linear.trash-bin-trash'] : null,
                    ]));
                @endphp
                @if($menu !== [])
                    <span class="flute-provider__more"><x-admin::more-menu :items="$menu" :quiet="true" /></span>
                @endif
            </div>
        </article>
    @endforeach
    @if($more !== [])
        <button type="button" class="flute-provider flute-provider--add" data-flute-action="createSocial">
            <span class="flute-provider__stack" aria-hidden="true">
                @foreach(array_slice($more, 0, 4) as $driver)
                    <span class="flute-provider__logo"><x-icon :path="$driver['icon']" /></span>
                @endforeach
            </span>
            <b class="flute-provider__name">{{ __('admin-social.providers.add') }}</b>
            <span class="flute-provider__desc">
                {{ count($more) > 3
                    ? __('admin-social.providers.add_more', [':names' => implode(', ', array_column(array_slice($more, 0, 3), 'label'))])
                    : implode(', ', array_column($more, 'label')) }}
            </span>
        </button>
    @endif
</div>
