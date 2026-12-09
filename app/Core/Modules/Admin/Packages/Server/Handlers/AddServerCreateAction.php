<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Handlers;

use Flute\Admin\Packages\Server\Pages\ServerAddPage;
use Flute\Admin\Packages\Server\Support\ServerAddDraft;
use Flute\Admin\Packages\Server\Support\ServerAuditor;
use Flute\Admin\Packages\Server\Support\ServerConnectionProbe;
use Flute\Admin\Packages\Server\Support\ServerSaver;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\Server;

final class AddServerCreateAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $wizard = ServerAddDraft::token($ctx);
        $draft = ServerAddDraft::get($wizard);

        if (( $draft['mod'] ?? '' ) === '' || ( $draft['ip'] ?? '' ) === '') {
            return ServerAddPage::expired();
        }

        // Draft first, posted fields over it; identity keys only from the draft.
        $input = array_merge($ctx->all(), array_intersect_key($draft, array_flip([
            'mod',
            'ip',
            'port',
            'rcon',
            'display_ip',
            'settings__query_port',
            'settings__rcon_port',
            'settings__query_token',
        ])));
        $input['enabled'] = true;
        if (trim((string) ( $input['name'] ?? '' )) === '') {
            $input['name'] = ServerAddDraft::fallbackName(
                $wizard,
                (string) $draft['mod'],
                (string) $draft['ip'],
                (string) $draft['port'],
            );
        }

        $server = new Server();
        $errors = ( new ServerSaver() )->save($server, $input);

        if ($errors !== []) {
            // Address-level errors belong to an earlier step: say so, send back.
            if (array_diff_key($errors, ['name' => true]) !== []) {
                return ActionResult::make()
                    ->toast(implode(' ', $errors), 'error')
                    ->location(ServerAddPage::url('address', $wizard));
            }

            return ActionResult::make()->validationErrors($errors);
        }

        ( new ServerAuditor() )->saved($server, 'admin.server.created');

        $status = ServerAddDraft::status($wizard);
        if (isset($status['rcon'])) {
            ServerConnectionProbe::remember($server, (string) $status['rcon']);
        }
        ServerAddDraft::clear($wizard);
        ServerAddDraft::merge($wizard, ['created' => ['id' => $server->id] + $status]);

        return ActionResult::make()
            ->location(ServerAddPage::url('plugins', $wizard, $server))
            ->withDedicatedAudit();
    }
}
