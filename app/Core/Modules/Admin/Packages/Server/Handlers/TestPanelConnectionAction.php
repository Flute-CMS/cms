<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Handlers;

use Flute\Admin\Packages\Server\Services\PanelProviderRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\PanelConnection;

final class TestPanelConnectionAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $connection = $id > 0 ? PanelConnection::findByPK($id) : null;

        if ($connection === null) {
            return ActionResult::make()->toast(__('admin-server.panel.errors.connection_missing'), 'error');
        }

        $key = (string) $connection->application_key !== ''
            ? (string) $connection->application_key
            : (string) $connection->client_key;

        if ($key === '') {
            return ActionResult::make()->toast(__('admin-server.import.errors.required'), 'error');
        }

        try {
            $servers = app(PanelProviderRegistry::class)->for($connection)->listServers($connection);
        } catch (\RuntimeException $e) {
            $connection->recordCheck(false, $e->getMessage());

            return ActionResult::make()->toast($e->getMessage(), 'error')->reload('panel-connections');
        }

        $connection->recordCheck(true);

        return ActionResult::make()
            ->toast(__('admin-server.panel.test_ok', ['%count%' => count($servers)]), 'success')
            ->reload('panel-connections');
    }
}
