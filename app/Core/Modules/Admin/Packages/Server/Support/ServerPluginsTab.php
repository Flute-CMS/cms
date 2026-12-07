<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Support;

use Flute\Admin\Packages\Server\Integrations\ServerScanService;
use Flute\Admin\Packages\Server\Pages\ServerPanelLinkPage;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Core\Api\GameLink\LinkLiveState;
use Flute\Core\Database\Entities\PanelConnection;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Servers\ServerConnections;
use Flute\Core\Servers\ServerConnectTokenService;

/**
 * The server Plugins tab: connected plugins, GameLink as one more plugin, the hosting panel row and site-module cards.
 */
final class ServerPluginsTab
{
    public const ID = 'server-view-plugins';

    public static function build(PageContext $ctx, Server $server, ?PanelConnection $panel): Component
    {
        $hasToken = app(ServerConnectTokenService::class)->hasToken($server);
        $live = LinkLiveState::get($server->id);

        $data = [
            'server' => $server,
            'rows' => PluginConnect::rows($server),
            'link' => [
                'live' => $live !== null,
                'tone' => !$hasToken ? 'muted' : ( $live !== null ? 'success' : 'warning' ),
                'text' => __(match (true) {
                    !$hasToken => 'admin-server.plugins.link.status_off',
                    $live !== null => 'admin-server.plugins.link.status_on',
                    default => 'admin-server.plugins.link.status_silent',
                }),
                'ago' => $live !== null ? ServerOverview::ago((int) ( $live['at'] ?? time() )) : null,
                'prefix' => (string) ( $server->connect_token_prefix ?? '' ),
            ],
            'panel' => $panel,
            'panelLabel' => $panel !== null
                ? $panel->name . ' · ' . ( PanelTypeCatalog::get($panel->type)->label ?? $panel->type )
                : null,
            'panelLogo' => $panel !== null ? PanelTypeCatalog::logoView($panel->type) : null,
            'panelOpen' =>
                $panel !== null && !$panel->isHostingToken() && (string) $server->panel_identifier !== ''
                    ? $panel->baseUrl() . '/server/' . $server->panel_identifier
                    : null,
            'panelLinkUrl' => ServerPanelLinkPage::url($server),
        ];

        $children = [
            self::raw('sv-plugins', 'admin-server::server-view.plugins', ['part' => 'head'] + $data),
            self::raw('sv-plugins-link', 'admin-server::server-view.plugins', ['part' => 'link'] + $data),
        ];

        // Setup only while the plugin is not talking to the site (open once a
        // token exists — the owner is mid-setup); connected = one line above.
        if ($live === null) {
            $children[] = Component::make('disclosure', 'sv-flute-link')
                ->props(['label' => 'admin-server.plugins.link.install', 'open' => $hasToken])
                ->children([self::raw('sv-connect', 'admin-server::server-view.connect', [
                    'server' => $server,
                    'hasToken' => $hasToken,
                    'siteUrl' => rtrim((string) url('/'), '/'),
                ])]);
        }

        $refused = (int) ( $live['refused'] ?? 0 );
        if ($refused > 0) {
            $children[] = Component::make('alert', 'sv-link-refused')->props([
                'variant' => 'warning',
                'text' => __('admin-server.plugins.link.refused', ['%count%' => $refused]),
            ]);
        }

        if ($hasToken) {
            $children[] = Component::make('disclosure', 'sv-link-advanced')
                ->props(['label' => 'admin-server.plugins.link.advanced', 'open' => $refused > 0])
                ->children(LinkTabBuilder::advanced($ctx, $server));
        }

        $children[] = self::raw('sv-plugins-panel', 'admin-server::server-view.plugins', ['part' => 'panel'] + $data);

        $cards = app(ServerConnections::class)->cards($server);
        if ($cards !== []) {
            $children[] = self::raw('sv-connect-cards', 'admin-server::server-view.connections', ['cards' => $cards]);
        }

        if ($panel !== null && (string) $server->panel_identifier !== '' && ServerScanService::supports($panel)) {
            $children[] = self::raw('sv-scan-zone', 'admin-server::partials.scan-zone', [
                'server' => $server,
                'defer' => PluginConnect::connections($server) !== [],
            ]);
        }

        return Component::make('stack', self::ID)->props(['gap' => 'md'])->children($children);
    }

    /** @param array<string, mixed> $data */
    private static function raw(string $id, string $view, array $data): Component
    {
        return Component::make('raw', $id)->props(['html' => (string) view($view, $data)->toHtml()]);
    }
}
