<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Pages;

use Flute\Admin\Packages\Server\Integrations\IntegrationCatalog;
use Flute\Admin\Packages\Server\Support\PluginConnect;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Core\Database\Entities\DatabaseConnection;
use Flute\Core\Database\Entities\Server;

/**
 * "Connect a plugin" to an existing server; editing opens on the form, prefilled, and secrets are never echoed.
 */
final class ServerDatabasePage extends Page
{
    public function title(): ?string
    {
        return 'admin-server.plugins.connect.page_title';
    }

    public function permission(): string|array|null
    {
        return 'admin.servers';
    }

    public function crumbParent(PageContext $ctx): ?array
    {
        $server = self::resolve($ctx)[0] ?? null;

        return (
            $server === null
                ? null
                : ['label' => (string) $server->name, 'href' => ServerViewPage::tabUrl($server, 'plugins')]
        );
    }

    /**
     * On edit the server always comes from the connection, never from `server`, so the parameter cannot move it.
     *
     * @return array{0: Server, 1: ?DatabaseConnection}|null
     */
    public static function resolve(PageContext $ctx): ?array
    {
        $connectionId = (int) $ctx->input('connection', 0);
        if ($connectionId > 0) {
            $connection = DatabaseConnection::findByPK($connectionId);

            return (
                $connection instanceof DatabaseConnection && $connection->server instanceof Server
                    ? [$connection->server, $connection]
                    : null
            );
        }

        $server = Server::findByPK((int) $ctx->input('server', 0));

        return $server instanceof Server ? [$server, null] : null;
    }

    public static function url(Server $server, string $plugin = ''): string
    {
        return (string) url(
            '/admin/servers/database?server='
            . $server->id
            . ( $plugin !== '' ? '&plugin=' . rawurlencode($plugin) : '' ),
        );
    }

    public function schema(PageContext $ctx): Schema
    {
        $resolved = self::resolve($ctx);
        if ($resolved === null) {
            return Schema::make([
                Component::make('page-header')->props([
                    'title' => 'admin-server.plugins.connect.page_title',
                    'back' => '/admin/servers',
                ]),
                Component::make('alert')->props([
                    'variant' => 'warning',
                    'text' => 'admin-server.messages.server_not_found',
                ]),
            ]);
        }

        [$server, $connection] = $resolved;
        $plugin = $connection !== null ? $connection->integration : (string) $ctx->input('plugin', '');
        $tab = ServerViewPage::tabUrl($server, 'plugins');

        if ($plugin === '') {
            $body = [
                Component::make('wizard-heading')->props([
                    'title' => 'admin-server.plugins.connect.pick_title',
                    'lead' => __('admin-server.plugins.connect.pick_lead', [
                        '%server%' => $server->name,
                    ]),
                ]),
                PluginConnect::picker(
                    $server,
                    static fn(string $key): string => self::url($server, $key),
                    self::url($server, 'flute-link'),
                ),
            ];
        } elseif ($plugin === 'flute-link') {
            $body = PluginConnect::linkSetup($server, self::url($server), $tab);
        } else {
            $body = PluginConnect::step(
                $server,
                $plugin,
                $connection,
                (string) url(
                    '/admin/servers/database?_action=connectPlugin&'
                    . ( $connection !== null ? 'connection=' . $connection->id : 'server=' . $server->id ),
                ),
                $connection !== null ? $tab : self::url($server),
            );
        }

        return Schema::make([
            Component::make('wizard', 'server-db-wizard')
                ->props([
                    'title' => $connection !== null
                        ? 'admin-server.plugins.connect.edit_title'
                        : 'admin-server.plugins.connect.page_title',
                    'exitUrl' => $tab,
                    'current' => $plugin === '' ? 'pick' : 'connect',
                    'wide' => $plugin === '',
                    'steps' => [
                        ['key' => 'pick', 'label' => 'admin-server.plugins.steps.pick', 'href' => self::url($server)],
                        ['key' => 'connect', 'label' => 'admin-server.plugins.steps.connect'],
                    ],
                ])
                ->children($body),
        ]);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();

        $registry->register(ActionDescriptor::make('connectPlugin')
            ->authorize('admin.servers')
            ->authorizeRecord(
                static fn(PageContext $c): ?object => self::resolve($c)[0] ?? null,
                'servers.update',
                'admin.servers',
            )
            ->handler(static function (PageContext $c): ActionResult {
                $resolved = self::resolve($c);
                if ($resolved === null) {
                    return ActionResult::make()->toast(__('admin-server.messages.server_not_found'), 'error');
                }
                [$server, $connection] = $resolved;
                $saved = PluginConnect::save($c, $server, $connection);
                if ($saved instanceof ActionResult) {
                    return $saved;
                }

                return ActionResult::make()
                    ->toast(__('admin-server.plugins.connect.ok', [
                        '%name%' => IntegrationCatalog::plugin($saved->integration)['label'],
                    ]))
                    ->location(ServerViewPage::tabUrl($server, 'plugins'))
                    ->withDedicatedAudit();
            }));

        return $registry;
    }
}
