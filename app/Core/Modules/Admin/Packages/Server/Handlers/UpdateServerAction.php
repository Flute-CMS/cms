<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Handlers;

use Flute\Admin\Packages\Server\Support\ServerAddDraft;
use Flute\Admin\Packages\Server\Support\ServerAuditor;
use Flute\Admin\Packages\Server\Support\ServerConnectionProbe;
use Flute\Admin\Packages\Server\Support\ServerSaver;
use Flute\Admin\Packages\Server\Surfaces\ServerEditSurface;
use Flute\Admin\Packages\Server\Surfaces\ServerFormBuilder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Settings\SettingsPersister;
use Flute\Core\Database\Entities\Server;

/**
 * Per-record authorization runs upstream from the trusted id; validation errors return inline.
 */
final class UpdateServerAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $server = $id > 0 ? Server::findByPK($id) : null;

        if ($server === null) {
            return ActionResult::make()->toast(__('admin-server.messages.server_not_found'), 'error');
        }

        $input = $ctx->all();
        if (array_key_exists('address', $input)) {
            [$input['ip'], $input['port']] = ServerAddDraft::parseAddress(
                (string) $input['address'],
                ServerAddDraft::defaultPort((string) ( $input['mod'] ?? $server->mod )),
            );
            if (preg_match(ServerAddDraft::HOST, $input['ip']) !== 1) {
                return ActionResult::make()->validationErrors(['address' => __('admin-server.add.address.invalid')]);
            }
        }

        $errors = ( new ServerSaver() )->save($server, $input);

        if ($errors !== []) {
            return ActionResult::make()->validationErrors(self::onAddress($errors));
        }

        ( new ServerAuditor() )->saved($server, 'admin.server.updated');

        $server = Server::findByPK($id) ?? $server;
        $rconTouched =
            trim((string) ( $input['rcon'] ?? '' )) !== ''
            || filter_var($input['rcon' . SettingsPersister::CLEAR_SUFFIX] ?? false, FILTER_VALIDATE_BOOLEAN);
        $rcon = $rconTouched ? app(ServerConnectionProbe::class)->checkRcon($server) : null;

        return ActionResult::make()
            ->toast(...match ($rcon['status'] ?? null) {
                'ok' => [__('admin-server.messages.rcon_ok'), 'success'],
                'fail' => [__('admin-server.messages.rcon_down'), 'warning'],
                default => [__('admin-server.messages.server_updated'), 'success'],
            })
            ->markClean(
                ServerFormBuilder::FORM_ID,
                ServerFormBuilder::form($server, ServerEditSurface::updateUrl($server))->snapshot(),
            )
            ->reload('server-view-header')
            ->reload('server-view-facts')
            ->withDedicatedAudit();
    }

    /**
     * The form has one address field; the saver still answers for ip and port.
     *
     * @param array<string, string> $errors
     * @return array<string, string>
     */
    private static function onAddress(array $errors): array
    {
        if (isset($errors['ip']) || isset($errors['port'])) {
            $errors['address'] = isset($errors['ip'])
                ? __('admin-server.add.address.invalid')
                : __('admin-server.fields.port.help');
            unset($errors['ip'], $errors['port']);
        }

        return $errors;
    }
}
