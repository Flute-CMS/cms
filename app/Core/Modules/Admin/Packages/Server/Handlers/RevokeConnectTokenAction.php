<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Handlers;

use Flute\Admin\Packages\Server\Pages\ServerViewPage;
use Flute\Admin\Support\AdminAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Servers\ServerConnectTokenService;

final class RevokeConnectTokenAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $server = $id > 0 ? Server::findByPK($id) : null;

        if ($server === null) {
            return ActionResult::make()->toast(__('admin-server.messages.server_not_found'), 'error');
        }

        app(ServerConnectTokenService::class)->revoke($server);

        ( new AdminAuditRecorder() )->record('admin.server.connect_token_revoked', 'server', (string) $server->id, [
            'server' => $server->name,
        ]);

        return ActionResult::make()
            ->toast(__('admin-server.connect.revoke_done'), 'success')
            ->reload('server-connect-queue')
            ->reload(ServerViewPage::PLUGINS_ID)
            ->reload('server-plugin-link')
            ->withDedicatedAudit();
    }
}
