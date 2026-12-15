<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Handlers;

use Flute\Admin\Packages\Server\Pages\ServerViewPage;
use Flute\Admin\Support\AdminAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Servers\ServerConnectTokenService;

/**
 * Rotates the pull token: only its hash is persisted; the plaintext is shown in a modal, never a toast.
 * The cache keeps it for a few minutes, per admin, so a slow or repeated modal load still shows it.
 * Not the session: it is last-writer-wins across parallel requests.
 */
final class ResetConnectTokenAction
{
    public const REVEAL_TTL = 600;

    public static function revealKey(int $serverId): string
    {
        return 'admin.server.connect_token_reveal.' . (int) ( user()->getCurrentUser()->id ?? 0 ) . '.' . $serverId;
    }

    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $server = $id > 0 ? Server::findByPK($id) : null;

        if ($server === null) {
            return ActionResult::make()->toast(__('admin-server.messages.server_not_found'), 'error');
        }

        $plain = app(ServerConnectTokenService::class)->reset($server);
        cache()->set(self::revealKey((int) $server->id), $plain, self::REVEAL_TTL);

        ( new AdminAuditRecorder() )->record('admin.server.connect_token_reset', 'server', (string) $server->id, [
            'server' => $server->name,
        ]);

        return ActionResult::make()
            ->openSurface('server.connect-token', [
                'record' => $server->id,
                'placement' => 'modal',
                'title' => __('admin-server.connect.token_modal_title'),
            ])
            ->reload('server-connect-queue')
            ->reload(ServerViewPage::PLUGINS_ID)
            ->reload('server-plugin-link')
            ->withDedicatedAudit();
    }
}
