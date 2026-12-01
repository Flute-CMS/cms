<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Handlers;

use Flute\Admin\Packages\Server\Pages\ServerViewPage;
use Flute\Admin\Packages\Server\Services\AdminServersService;
use Flute\Admin\Packages\Server\Support\ServerAuditor;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\DatabaseConnection;
use Flute\Core\Database\Entities\Server;

/**
 * The parent server is captured before deletion so the edit surface can reopen with a fresh connection list.
 */
final class DeleteDbConnectionAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $connectionId = (int) $ctx->input('id');
        $connection = $connectionId > 0 ? DatabaseConnection::findByPK($connectionId) : null;

        if (!$connection instanceof DatabaseConnection) {
            return ActionResult::make()->toast(__('admin-server.messages.connection_not_found'), 'error');
        }

        $server = $connection->server;

        try {
            app(AdminServersService::class)->deleteDbConnection($connectionId);
        } catch (\Throwable $e) {
            return ActionResult::make()->toast(__('admin-server.messages.connection_not_found'), 'error');
        }

        if ($server instanceof Server) {
            ( new ServerAuditor() )->dbConnection('admin.server.db_connection_deleted', $connection, $server);
        }

        return ActionResult::make()
            ->toast(__('admin-server.messages.connection_delete_success'), 'success')
            ->reload(ServerViewPage::PLUGINS_ID)
            ->withDedicatedAudit();
    }
}
