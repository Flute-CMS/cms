<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Pages;

use Flute\Admin\Packages\Server\Contracts\PanelProvider;
use Flute\Admin\Packages\Server\Controllers\ServerConsoleController;
use Flute\Admin\Packages\Server\Handlers\ApplyServerScanAction;
use Flute\Admin\Packages\Server\Handlers\DeleteDbConnectionAction;
use Flute\Admin\Packages\Server\Handlers\DeleteServerAction;
use Flute\Admin\Packages\Server\Handlers\OpenEditServerAction;
use Flute\Admin\Packages\Server\Handlers\PanelRestartAction;
use Flute\Admin\Packages\Server\Handlers\PanelStartAction;
use Flute\Admin\Packages\Server\Handlers\PanelStopAction;
use Flute\Admin\Packages\Server\Handlers\TestStoredDbConnectionAction;
use Flute\Admin\Packages\Server\Handlers\ToggleServerAction;
use Flute\Admin\Packages\Server\Services\PanelProviderRegistry;
use Flute\Admin\Packages\Server\Services\ServerLiveStatusService;
use Flute\Admin\Packages\Server\Support\ServerExtensions;
use Flute\Admin\Packages\Server\Support\ServerGames;
use Flute\Admin\Packages\Server\Support\ServerOverview;
use Flute\Admin\Packages\Server\Support\ServerPluginsTab;
use Flute\Admin\Packages\Server\Surfaces\ServerEditSurface;
use Flute\Admin\Packages\Server\Surfaces\ServerFormBuilder;
use Flute\Admin\Packages\Server\Surfaces\ServerPlayerSurface;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Core\Api\GameLink\LinkLiveState;
use Flute\Core\Database\Entities\DatabaseConnection;
use Flute\Core\Database\Entities\PanelConnection;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Servers\ConnectAddresses;
use Flute\Core\Servers\ServerConnectTokenService;
use Flute\Core\Servers\ServerPlayerHistory;

/**
 * Single-server page (/admin/servers/{id}): header with live numbers, main tabs, and a side column of channel health.
 */
final class ServerViewPage extends Page
{
    public const PLUGINS_ID = ServerPluginsTab::ID;

    public const ONLINE_ID = 'sv-online';

    public function title(): ?string
    {
        return 'admin-server.view.title';
    }

    public function permission(): string|array|null
    {
        return 'admin.servers.view';
    }

    public static function tabUrl(Server $server, string $key): string
    {
        $index = array_search($key, self::tabKeys($server), true);

        return url('/admin/servers/' . $server->id) . ( $index === false ? '' : '#tab-' . $index );
    }

    public static function settingsUrl(Server $server): string
    {
        return self::tabUrl($server, 'settings');
    }

    /**
     * Display order matters: deep links address tabs by position, so every link goes through here.
     *
     * @return list<string>
     */
    public static function tabKeys(Server $server): array
    {
        $keys = ['overview'];
        // The console only sends commands, which take admin.servers; a viewer gets no tab.
        if ((bool) user()->can('admin.servers') && self::hasConsole($server)) {
            $keys[] = 'console';
        }
        if (ServerPlayerHistory::lastSample($server->id) !== null) {
            $keys[] = 'players';
        }

        $keys[] = 'plugins';
        // Settings edit the server, which takes admin.servers too.
        if ((bool) user()->can('admin.servers')) {
            $keys[] = 'settings';
        }

        return $keys;
    }

    public function schema(PageContext $ctx): Schema
    {
        $id = (int) $ctx->routeParam('id', '0');
        $server = $id > 0 ? Server::findByPK($id) : null;

        if ($server === null) {
            return Schema::make([
                Component::make('empty-state', 'server-view-missing')
                    ->props([
                        'icon' => 'sl.linear.server',
                        'title' => 'admin-server.messages.server_not_found',
                        'description' => 'admin-server.page.missing_desc',
                    ])
                    ->children([Component::make('link', 'server-view-missing-back')->props([
                        'label' => 'admin-server.view.back',
                        'href' => (string) url('/admin/servers'),
                        'variant' => 'secondary',
                    ])]),
            ]);
        }

        $panel = self::panelConnection($server);
        $snapshot = $server->enabled ? app(ServerLiveStatusService::class)->snapshot($server) : ['online' => false];
        $link = LinkLiveState::get($server->id);
        $keys = self::tabKeys($server);
        $tabUrls = [];
        foreach ($keys as $i => $key) {
            $tabUrls[$key] = '#tab-' . $i;
        }

        $side = [
            $this->raw('sv-health', 'admin-server::server-view.health', [
                'rows' => ServerOverview::health(
                    $server,
                    $snapshot,
                    $link,
                    app(ServerConnectTokenService::class)->hasToken($server),
                    $panel,
                    self::databases($server),
                    $tabUrls,
                ),
            ]),
            Component::make('card', 'sv-details')
                ->props(['title' => 'admin-server.view.details_title'])
                ->children([Component::make('fact-list', 'sv-facts')->props([
                    'items' => ServerOverview::facts($server, $snapshot, $link),
                ])]),
        ];

        $module = ServerExtensions::header($ctx, $server);

        return Schema::make([
            $this->hero($server, $panel, $snapshot, $link, $tabUrls, $module),
            $this->tabs($ctx, $server, $keys, $panel, $snapshot, $link, $side),
        ]);
    }

    /**
     * @param array<string, mixed> $snapshot
     * @param array<string, mixed>|null $link
     * @param array<string, string> $tabUrls
     * @param array<string, mixed> $module header badges, quick actions and their overflow from modules
     */
    private function hero(
        Server $server,
        ?PanelConnection $panel,
        array $snapshot,
        ?array $link,
        array $tabUrls,
        array $module,
    ): Component {
        $mod = (string) $server->mod;
        $address = $server->getConnectionString();
        $identifier = (string) $server->panel_identifier;
        $canPower = $panel !== null && (string) $panel->client_key !== '' && $identifier !== '';
        $hasPanel = $canPower && app(PanelProviderRegistry::class)->for($panel)->providesMetrics();

        $menu = isset($tabUrls['settings'])
            ? [[
                'label' => 'admin-server.view.tabs.settings',
                'icon' => 'sl.linear.pen-2',
                'href' => $tabUrls['settings'],
            ]]
            : [];
        if ($panel !== null && !$panel->isHostingToken() && $identifier !== '') {
            $menu[] = [
                'label' => 'admin-server.view.open_in_panel',
                'icon' => 'sl.linear.square-arrow-right-up',
                'href' => $panel->baseUrl() . '/server/' . $identifier,
                'external' => true,
            ];
        }

        $menu = [...$module['moreActions'], ...$menu];
        unset($module['moreActions']);

        return $this->raw('sv-hero', 'admin-server::server-view.hero', [
            'server' => $server,
            'snapshot' => $snapshot,
            'game' => ServerGames::name($mod),
            'address' => $address,
            'connectUrl' => ConnectAddresses::connectUrl($mod, $address),
            'spareAddresses' => count(ConnectAddresses::of($server)) - 1,
            'art' => ctype_digit($mod)
                ? 'https://cdn.cloudflare.steamstatic.com/steam/apps/' . $mod . '/capsule_sm_120.jpg'
                : null,
            'canPower' => $canPower,
            'hasPanel' => $hasPanel,
            'hasTps' => isset($link['metrics']['tps']),
            // Minecraft worlds have no map name to report.
            'hasMap' => !str_starts_with($mod, 'minecraft'),
            'spark' => ServerPlayerHistory::percents($server->id, (int) ( $snapshot['maxPlayers'] ?? 0 )),
            'menu' => $menu,
            ...$module,
        ]);
    }

    /**
     * @param list<string> $keys
     * @param array<string, mixed> $snapshot
     * @param array<string, mixed>|null $link
     * @param list<Component> $side health and details, shown beside the overview only
     */
    private function tabs(
        PageContext $ctx,
        Server $server,
        array $keys,
        ?PanelConnection $panel,
        array $snapshot,
        ?array $link,
        array $side,
    ): Component {
        $tabs = [];
        foreach ($keys as $key) {
            $tabs[] = Component::make('tab')
                ->props(['label' => 'admin-server.page.tabs.' . $key])
                ->children(match ($key) {
                    'overview' => [
                        Component::make('split', 'server-view-body')
                            ->props(['side' => 'sm', 'compact' => true])
                            ->children([
                                Component::make('stack', 'sv-overview')
                                    ->props(['gap' => 'md'])
                                    ->children([
                                        ...(
                                            $panel === null && $ctx->can('admin.servers')
                                                ? [Component::make('hint', 'sv-panel-hint')
                                                    ->props([
                                                        'key' => 'server-panel',
                                                        'icon' => 'sl.linear.server',
                                                        'title' => 'admin-server.hints.server_panel_title',
                                                        'text' => 'admin-server.hints.server_panel',
                                                    ])
                                                    ->children([
                                                        Component::make('button')->props([
                                                            'label' => 'admin-server.hints.server_panel_action',
                                                            'variant' => 'secondary',
                                                            'href' => ServerPanelLinkPage::url($server),
                                                        ]),
                                                    ])]
                                                : []
                                        ),
                                        ...$this->overview($server, $snapshot, $link),
                                    ]),
                                ...$side,
                            ]),
                    ],
                    'console' => [$this->raw('sv-console', 'admin-server::server-view.console', [
                        'server' => $server,
                        'commands' => ServerOverview::commands($server)[0],
                        'quick' => ServerOverview::commands($server)[1],
                    ])],
                    'players' => [$this->raw('sv-history', 'admin-server::server-view.history', [
                        'server' => $server->id,
                        'period' => ServerPlayerHistory::defaultPeriod($server->id) ?? '24h',
                        'max' => (int) ( $snapshot['maxPlayers'] ?? $link['max_players'] ?? 0 ),
                    ])],
                    'plugins' => [ServerPluginsTab::build($ctx, $server, $panel)],
                    default => [
                        Component::make('card', 'sv-settings')->children([
                            ServerFormBuilder::form($server, ServerEditSurface::updateUrl($server)),
                        ]),
                        $this->raw('sv-danger', 'admin-server::server-view.danger', [
                            'server' => $server,
                            'canDelete' => $ctx->can('admin.servers'),
                        ]),
                    ],
                });
        }

        // Module tabs go last: deep links address the tabs above by position.
        return Component::make('tabs', 'server-view-tabs')
            ->props(['layout' => 'side'])
            ->children([...$tabs, ...ServerExtensions::tabs($ctx, $server)]);
    }

    /**
     * @param array<string, mixed> $snapshot
     * @param array<string, mixed>|null $link
     * @return list<Component>
     */
    private function overview(Server $server, array $snapshot, ?array $link): array
    {
        $online = !empty($snapshot['online']);
        $children = [];

        if (!$server->enabled || !$online) {
            $children[] = $this->raw('sv-notice', 'admin-server::server-view.notice', [
                'server' => $server,
                'kind' => $server->enabled ? 'offline' : 'disabled',
                'checks' => $server->enabled ? ServerOverview::offlineChecks($server, $link, $snapshot, [
                        'plugins' => self::tabUrl($server, 'plugins'),
                    ]) : [],
                'checked' => ServerOverview::checkedAgo($snapshot),
            ]);
        }

        $players = ServerOverview::online($link, $snapshot);
        $children[] = $this->raw(self::ONLINE_ID, 'admin-server::server-view.online', [
            'serverId' => $server->id,
            'online' => $online,
            'rows' => $players['rows'],
            'max' => (int) ( $snapshot['maxPlayers'] ?? 0 ),
            'actions' => $players['source'] === 'link' ? ServerPlayerSurface::kinds($server->id) : [],
            'source' => $players['source'],
        ]);

        $children[] = $this->raw('sv-activity', 'admin-server::server-view.activity', [
            'items' => ServerOverview::activity($server),
            'journalUrl' => user()->can('admin.journal')
                ? (string) url('/admin/journal?journal-table_filters[entity]=server')
                : null,
        ]);

        return $children;
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();
        \Flute\Admin\Packages\Server\Support\DeliveryActions::register(
            $registry,
            (string) url('/admin/servers/' . (int) $ctx->routeParam('id', '0')),
        );
        $update = [
            'openEditServer' => OpenEditServerAction::class,
            'panelStart' => PanelStartAction::class,
            'panelStop' => PanelStopAction::class,
            'panelRestart' => PanelRestartAction::class,
            'applyScan' => ApplyServerScanAction::class,
            'toggleServer' => ToggleServerAction::class,
        ];

        foreach ($update as $name => $handler) {
            $registry->register(
                ActionDescriptor::make($name)
                    ->authorize('admin.servers')
                    ->authorizeRecord(self::recordResolver(), 'servers.update', 'admin.servers')
                    ->requiresElevation(in_array($name, ['panelStart', 'panelStop', 'panelRestart'], true))
                    ->handler($handler),
            );
        }

        // Stored-connection row actions re-authorize the owning server.
        $registry->register(
            ActionDescriptor::make('testStoredDbConnection')
                ->authorize('admin.servers')
                ->authorizeRecord(self::connectionResolver(), 'servers.update', 'admin.servers')
                ->handler(TestStoredDbConnectionAction::class),
        );

        $registry->register(
            ActionDescriptor::make('deleteDbConnection')
                ->authorize('admin.servers')
                ->authorizeRecord(self::connectionResolver(), 'servers.delete', 'admin.servers')
                ->handler(DeleteDbConnectionAction::class),
        );

        // Unlink keeps the server but drops its power buttons, panel console and resources.
        $registry->register(ActionDescriptor::make('unlinkPanel')
            ->authorize('admin.servers')
            ->authorizeRecord(self::recordResolver(), 'servers.update', 'admin.servers')
            ->handler(static function (PageContext $c): ActionResult {
                $server = Server::findByPK((int) $c->input('id'));
                if ($server === null) {
                    return ActionResult::make()->toast(__('admin-server.messages.server_not_found'), 'error');
                }
                $server->panel_connection_id = null;
                $server->panel_identifier = null;
                $server->save();
                cache()->delete('admin.server.status.' . $server->id);

                return ActionResult::make()
                    ->toast(__('admin-server.panels.server.unlinked'))
                    ->location(self::tabUrl($server, 'plugins'));
            }));

        $registry->register(ActionDescriptor::make('recheckServer')
            ->authorize('admin.servers.view')
            ->authorizeRecord(self::recordResolver(), 'servers.view', 'admin.servers.view')
            ->handler(static function (PageContext $c): ActionResult {
                $id = (int) $c->input('id');
                cache()->delete('admin.server.status.' . $id);

                return ActionResult::make()->location((string) url('/admin/servers/' . $id));
            }));

        // From its own page a deleted server has nowhere to reload: go to the list.
        $registry->register(ActionDescriptor::make('deleteServer')
            ->authorize('admin.servers')
            ->authorizeRecord(self::recordResolver(), 'servers.delete', 'admin.servers')
            ->handler(static function (PageContext $c): ActionResult {
                $id = (int) $c->input('id');
                $result = app(DeleteServerAction::class)($c);

                return Server::findByPK($id) === null ? $result->location((string) url('/admin/servers')) : $result;
            }));

        // The route names the server; `id` in the input may be a connection row.
        $id = (int) ( $ctx->routeParam('id', '0') ?: $ctx->input('id') );
        $server = $id > 0 ? Server::findByPK($id) : null;

        return $server === null
            ? $registry
            : ServerExtensions::actions($registry, $ctx, $server, (string) url('/admin/servers/' . $id));
    }

    private static function hasConsole(Server $server): bool
    {
        if (trim((string) $server->rcon) !== '' || ServerConsoleController::linkConsole($server)) {
            return true;
        }

        $panel = self::panelConnection($server);

        return (
            $panel !== null
            && (string) $panel->client_key !== ''
            && app(PanelProviderRegistry::class)->for($panel)->consoleTransport() !== PanelProvider::CONSOLE_NONE
        );
    }

    private static function recordResolver(): callable
    {
        return static fn(PageContext $c): ?object => ( $id = (int) $c->input('id') ) > 0 ? Server::findByPK($id) : null;
    }

    private static function connectionResolver(): callable
    {
        return static function (PageContext $c): ?object {
            $conn = ( $id = (int) $c->input('id') ) > 0 ? DatabaseConnection::findByPK($id) : null;

            return $conn instanceof DatabaseConnection ? $conn->server : null;
        };
    }

    private static function panelConnection(Server $server): ?PanelConnection
    {
        $id = (int) ( $server->panel_connection_id ?? 0 );
        $connection = $id > 0 ? PanelConnection::findByPK($id) : null;

        return $connection !== null && $connection->enabled ? $connection : null;
    }

    /** @return list<DatabaseConnection> */
    private static function databases(Server $server): array
    {
        return $server->dbconnections;
    }

    /** @param array<string, mixed> $data */
    private function raw(string $id, string $view, array $data): Component
    {
        return Component::make('raw', $id)->props(['html' => (string) view($view, $data)->toHtml()]);
    }
}
