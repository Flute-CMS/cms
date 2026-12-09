@php
    /** @var \Flute\Core\Database\Entities\Player $player */
    /** @var \Flute\Core\Database\Entities\User|null $user */
    /** @var array $badges module/core header badges */
    /** @var array{lead: list<array<string, mixed>>, menu: list<array<string, mixed>>} $quickActions module quick actions */
    /** @var list<array{name: string, color: ?string}> $roles */
    /** @var array{icon: string, label: string, ref: string}|null $primary */
    /** @var array{balance: bool, payments: bool, roles: bool, manage: bool, self: bool} $can */
    $tone = fn(string $t) => in_array($t, ['danger', 'warning', 'success'], true) ? $t : 'muted';
    $name = $player->name ?: ($user?->name ?? '#' . ($player->id ?? ''));
    $blocked = $user?->isBlocked() ?? false;
    // A player may carry several site accounts under one game name; the actions here go to this one.
    $account = $user !== null && (string) $user->name !== '' && (string) $user->name !== $name ? (string) $user->name : null;
    $modal = '{"type":"modal"}';
    $attrs = static function (array $attrs): string {
        $out = '';
        foreach ($attrs as $key => $value) {
            $out .= $value === null ? '' : ' ' . $key . '="' . e((string) $value) . '"';
        }

        return $out;
    };

    // The page's own actions over the account, as menu rows; a module's stand between them and the account chores.
    $own = [];
    if ($user && $can['balance']) {
        $own[] = ['label' => 'admin-players.actions.balance', 'icon' => 'sl.linear.wallet', 'rowId' => $user->id,
            'attrs' => ['data-flute-surface-open' => 'players.balance', 'data-surface-params' => $modal]];
    }
    if ($user && $can['roles']) {
        $own[] = ['label' => 'admin-players.actions.role', 'icon' => 'sl.linear.shield-user', 'rowId' => $user->id,
            'attrs' => ['data-flute-surface-open' => 'players.role', 'data-surface-params' => $modal]];
    }
    if ($user && $can['manage'] && !$can['self']) {
        $own[] = $blocked
            ? ['label' => 'admin-players.actions.unban', 'icon' => 'sl.linear.lock-unlocked', 'rowId' => $user->id,
                'attrs' => ['data-flute-action' => 'unblockUser', 'data-confirm' => __('admin-users.confirms.unblock_user')]]
            : ['label' => 'admin-players.actions.ban', 'icon' => 'sl.linear.lock', 'rowId' => $user->id,
                'attrs' => ['data-flute-surface-open' => 'players.ban', 'data-surface-params' => $modal]];
    }

    $chores = [];
    if ($user && $user->profileUrlForViewer() !== null) {
        $chores[] = ['label' => 'admin-players.open_public_profile', 'icon' => 'sl.linear.square-arrow-right-up', 'href' => $user->profileUrlForViewer()];
    }
    if ($user && $can['manage']) {
        $chores[] = ['label' => 'admin-players.sessions', 'icon' => 'sl.linear.smartphone', 'attrs' => ['data-player-jump' => 'user-sessions-card']];
        $chores[] = ['label' => 'admin-users.buttons.export_user_data', 'icon' => 'sl.linear.download', 'rowId' => $user->id,
            'attrs' => ['data-flute-action' => 'exportUserData']];
    }
    if (isset($player->id) && ai()->assistant()) {
        $chores[] = ['label' => 'admin.shell.ai.ask_about', 'icon' => 'flute.ai',
            'attrs' => ['data-ai-ask' => json_encode(['kind' => 'player', 'id' => (string) $player->id, 'label' => $name], JSON_UNESCAPED_UNICODE)]];
    }

    $danger = [];
    if ($user && $can['manage'] && !$can['self']) {
        $danger[] = ['label' => 'admin-users.buttons.erase_user_data', 'icon' => 'sl.linear.eraser', 'danger' => true, 'rowId' => $user->id,
            'attrs' => ['data-flute-action' => 'eraseUserData', 'data-confirm' => __('admin-users.confirms.erase_user_data')]];
        $danger[] = ['label' => 'admin-users.buttons.delete_user', 'icon' => 'sl.linear.trash-bin-trash', 'danger' => true, 'rowId' => $user->id,
            'attrs' => ['data-flute-action' => 'deleteUser', 'data-confirm' => __('admin-users.confirms.delete_user')]];
    }

    // The row keeps the main action and two more: a module's first, else the page's own.
    $lead = array_slice([...($quickActions['lead'] ?? []), ...array_slice($own, $user && $can['balance'] ? 1 : 0)], 0, 2);

    // The menu holds what the row does not show: the account's own actions, then the modules', then chores.
    $shown = array_map(static fn (array $item): string => (string) __($item['label']), $lead);
    if ($user && $can['balance']) {
        $shown[] = (string) __('admin-players.actions.balance');
    }
    $hidden = static fn (array $items): array => array_values(array_filter($items, static fn (array $item): bool => !in_array((string) __($item['label']), $shown, true)));

    // Module actions come in sections named as the card's rail groups once there is more than one.
    $modules = [];
    $module = $hidden($quickActions['menu'] ?? []);
    $titled = count(array_unique(array_column($module, 'group'))) > 1;
    foreach ($module as $at => $item) {
        if ($titled && ($at === 0 || $module[$at - 1]['group'] !== $item['group'])) {
            $modules[] = ['heading' => 'admin-players.groups.' . $item['group']];
        }
        $modules[] = $item;
    }

    $ownItems = $hidden($own);
    if ($titled && $ownItems !== []) {
        array_unshift($ownItems, ['heading' => 'admin-players.groups.account']);
    }

    $menu = [];
    foreach ([$ownItems, $modules, $chores, $danger] as $part) {
        if ($part !== []) {
            array_push($menu, ...($menu === [] || isset($part[0]['heading']) ? [] : [null]), ...$part);
        }
    }
@endphp
<header class="player-hero">
    <a class="player-hero__back" href="{{ url('/admin/players') }}">
        <x-icon path="sl.linear.arrow-left" />
        <span>{{ __('admin-players.directory.title') }}</span>
    </a>

    <div class="player-hero__main">
        <span class="player-hero__avatar">
            @if(($avatar = $user?->getAvatarUrl() ?? '') !== '')
                <img src="{{ $avatar }}" alt="" loading="lazy" data-img-error="remove">
            @else
                <span class="player-hero__initial">{{ mb_strtoupper(mb_substr($name, 0, 1)) }}</span>
            @endif
        </span>

        <div class="player-hero__ident">
            <h1 class="player-hero__name">{{ $name }}</h1>
            <div class="player-hero__chips">
                @foreach($roles as $role)
                    <span class="player-roles__pill" @if($color = \Flute\Admin\UI\Support\PickerSources::color($role['color'])) style="--player-role-color: {{ $color }};" @endif>{{ $role['name'] }}</span>
                @endforeach
                @foreach($badges as $badge)
                    <span class="flute-badge flute-badge--{{ $tone($badge->tone) }}">
                        @if($badge->icon)<x-icon :path="$badge->icon" />@endif
                        {{ $badge->label }}
                    </span>
                @endforeach
                @if($account !== null)
                    <span class="flute-badge">{{ __('admin-players.directory.status.account', ['name' => $account]) }}</span>
                @endif
                @if(!$user)
                    <span class="flute-badge">{{ __('admin-players.directory.status.game_only') }}</span>
                @endif
            </div>
            @if($primary)
                <button type="button" class="player-hero__primary" data-flute-copy="{{ $primary['ref'] }}" data-tooltip="{{ __('def.copy') }}">
                    <x-icon :path="$primary['icon']" />
                    <span class="player-hero__primary-label">{{ $primary['label'] }}</span>
                    <span class="player-hero__primary-ref">{{ $primary['ref'] }}</span>
                    <x-icon path="sl.linear.copy" class="player-hero__copy" />
                </button>
            @endif
        </div>

        <div class="player-hero__actions">
            @if($user && $can['balance'])
                <button type="button" class="flute-ui-button flute-ui-button--primary flute-ui-button--small"
                    data-flute-surface-open="players.balance" data-row-id="{{ $user->id }}" data-surface-params='{{ $modal }}'>
                    <x-icon path="sl.linear.wallet" />
                    <span>{{ __('admin-players.actions.balance') }}</span>
                </button>
            @elseif($user && $can['payments'])
                {{-- Shown locked rather than missing, so a staff card does not look like another kind of page. --}}
                <span data-tooltip="{{ __($can['self'] ? 'admin-players.actions.balance_self' : 'admin-players.actions.balance_peer') }}">
                    <button type="button" class="flute-ui-button flute-ui-button--secondary flute-ui-button--small" disabled>
                        <x-icon path="sl.linear.wallet" />
                        <span>{{ __('admin-players.actions.balance') }}</span>
                    </button>
                </span>
            @endif
            @foreach($lead as $item)
                <button type="button" class="flute-ui-button flute-ui-button--secondary flute-ui-button--small"
                    data-row-id="{{ $item['rowId'] ?? ($player->id ?? '') }}" {!! $attrs($item['attrs']) !!}>
                    @if($item['icon'])<x-icon :path="$item['icon']" />@endif
                    <span>{{ __($item['label']) }}</span>
                </button>
            @endforeach

            @if($menu !== [])
                <details class="player-hero__more" data-player-actions>
                    <summary class="flute-ui-button flute-ui-button--secondary flute-ui-button--small">
                        <x-icon path="sl.linear.bolt" />
                        <span>{{ __('admin-players.actions.all') }}</span>
                        <x-icon path="sl.linear.alt-arrow-down" />
                    </summary>
                    <div class="player-hero__menu">
                        <label class="player-hero__find">
                            <x-icon path="sl.linear.magnifer" />
                            <input type="search" autocomplete="off" data-player-actions-filter
                                placeholder="{{ __('admin-players.actions.find') }}" aria-label="{{ __('admin-players.actions.find') }}">
                        </label>
                        <div class="player-hero__items" role="menu">
                            @foreach($menu as $item)
                                @if($item === null)
                                    <span class="player-hero__gap" role="separator"></span>
                                @elseif(isset($item['heading']))
                                    <span class="player-hero__gap player-hero__group" role="presentation">{{ __($item['heading']) }}</span>
                                @elseif(isset($item['href']))
                                    <a role="menuitem" href="{{ $item['href'] }}" target="_blank" rel="noopener">
                                        <x-icon :path="$item['icon']" />{{ __($item['label']) }}
                                    </a>
                                @else
                                    <button type="button" role="menuitem" @class(['is-danger' => $item['danger'] ?? false])
                                        data-row-id="{{ $item['rowId'] ?? ($player->id ?? '') }}" {!! $attrs($item['attrs']) !!}>
                                        @if($item['icon'])<x-icon :path="$item['icon']" />@endif{{ __($item['label']) }}
                                    </button>
                                @endif
                            @endforeach
                            <p class="player-hero__none" data-player-actions-none hidden>{{ __('admin-players.actions.none') }}</p>
                        </div>
                    </div>
                </details>
            @endif
        </div>
    </div>
</header>
<script src="@at('Core/Modules/Admin/Packages/Players/Resources/assets/js/player-detail.js', true)" defer @nonce></script>
