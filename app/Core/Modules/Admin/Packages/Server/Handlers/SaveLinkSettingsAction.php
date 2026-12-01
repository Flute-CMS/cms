<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Handlers;

use Flute\Admin\Support\AdminAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Api\GameLink\LinkIdentity;
use Flute\Core\Api\Http\Controllers\LinkApiController;
use Flute\Core\Database\Entities\Server;

final class SaveLinkSettingsAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $server = $id > 0 ? Server::findByPK($id) : null;

        if ($server === null) {
            return ActionResult::make()->toast(__('admin-server.messages.server_not_found'), 'error');
        }

        $values = [];
        foreach ([
            LinkApiController::SETTING_ALLOW_CHARGE,
            LinkApiController::SETTING_ALLOW_LOGIN,
        ] as $key) {
            $values[$key] = filter_var($ctx->input($key, false), FILTER_VALIDATE_BOOLEAN);
        }

        $mode = (string) $ctx->input(LinkIdentity::SETTING_AUTH_MODE, LinkIdentity::MODE_ONLINE);
        $values[LinkIdentity::SETTING_AUTH_MODE] = in_array($mode, LinkIdentity::MODES, true)
            ? $mode
            : LinkIdentity::MODE_ONLINE;

        $server->setSettings(array_merge($server->getSettings(), $values));
        $server->saveOrFail();

        ( new AdminAuditRecorder() )->record('admin.server.link_settings', 'server', (string) $server->id, $values);

        return ActionResult::make()
            ->toast(__('admin-server.link.settings_saved'), 'success')
            ->markClean('server-link-settings')
            ->withDedicatedAudit();
    }
}
