<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Handlers;

use Flute\Admin\Packages\Server\Services\PanelProviderRegistry;
use Flute\Admin\Packages\Server\Support\PanelConnectionBuilder;
use Flute\Admin\Packages\Server\Support\PanelTypeCatalog;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\PanelConnection;

/**
 * Pulls the server list into a one-time cache token; credentials never travel in a URL.
 */
final class FetchPanelServersAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $connectionId = (int) $ctx->input('connection_id');
        $connection = $connectionId > 0 ? PanelConnection::findByPK($connectionId) : null;

        if ($connectionId > 0 && ( $connection === null || !$connection->enabled )) {
            return ActionResult::make()->toast(__('admin-server.panel.errors.connection_missing'), 'error');
        }

        if ($connection !== null) {
            try {
                $servers = app(PanelProviderRegistry::class)->for($connection)->listServers($connection);
            } catch (\RuntimeException $e) {
                return ActionResult::make()->toast($e->getMessage(), 'error');
            }

            if ($servers === []) {
                return ActionResult::make()->toast(__('admin-server.import.errors.no_servers'), 'error');
            }

            return $this->stash($connection->type, $connection, $servers);
        }

        $type = PanelTypeCatalog::get((string) $ctx->input('panel'));

        if ($type === null) {
            return ActionResult::make()->toast(__('admin-server.import.errors.required'), 'error');
        }

        $connection = new PanelConnection();
        PanelConnectionBuilder::applyWizard($connection, $type, $ctx);

        if ((string) $connection->client_key === '' && (string) $connection->application_key === '') {
            return ActionResult::make()->toast(__('admin-server.import.errors.required'), 'error');
        }

        try {
            $servers = app(PanelProviderRegistry::class)->for($connection)->listServers($connection);
        } catch (\RuntimeException $e) {
            return ActionResult::make()->toast($e->getMessage(), 'error');
        }

        if ($servers === []) {
            return ActionResult::make()->toast(__('admin-server.import.errors.no_servers'), 'error');
        }

        if ((string) $ctx->input('save_connection') === '1') {
            $host = (string) ( parse_url($connection->url, PHP_URL_HOST) ?: '' );
            // The owner's name, else the host (no provider API returns a panel name).
            $name = trim((string) $ctx->input('connection_name'));
            if ($name === '') {
                $name = $type->isTokenOnly() || $host === '' ? (string) ( $servers[0]['name'] ?? $type->label ) : $host;
            }
            $connection->name = mb_substr($name, 0, 255);
            $connection->recordCheck(true); // it just answered; saves the connection
        } else {
            $connection = null;
        }

        return $this->stash($type->key, $connection, $servers);
    }

    /**
     * @param list<array<string, mixed>> $servers
     */
    private function stash(string $panel, ?PanelConnection $connection, array $servers): ActionResult
    {
        $token = bin2hex(random_bytes(12));
        cache()->set(
            'admin.server.panel_import.' . $token,
            [
                'panel' => $panel,
                'connection_id' => $connection?->id,
                'servers' => $servers,
            ],
            900,
        );

        return ActionResult::make()->location((string) url('/admin/servers/import?step=select&token=' . $token));
    }
}
