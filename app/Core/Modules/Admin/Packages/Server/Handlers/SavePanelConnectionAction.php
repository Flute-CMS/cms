<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Handlers;

use Flute\Admin\Packages\Server\Support\PanelConnectionBuilder;
use Flute\Admin\Packages\Server\Support\PanelTypeCatalog;
use Flute\Admin\Packages\Server\Surfaces\PanelConnectionSurface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\PanelConnection;

/**
 * Empty submitted key fields keep the stored secrets unless the address changed; column mapping is delegated to PanelConnectionBuilder.
 */
final class SavePanelConnectionAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $connection = $id > 0 ? PanelConnection::findByPK($id) : new PanelConnection();

        if ($connection === null) {
            return ActionResult::make()->toast(__('admin-server.panel.errors.connection_missing'), 'error');
        }

        $name = trim((string) $ctx->input('name'));

        if ($name === '') {
            return ActionResult::make()->toast(__('admin-server.import.errors.required'), 'error');
        }

        $typeKey = $id > 0 ? $connection->type : (string) $ctx->input('type');
        $type = PanelTypeCatalog::get($typeKey) ?? PanelTypeCatalog::get(PanelConnection::TYPE_PTERODACTYL);

        $connection->name = mb_substr($name, 0, 255);
        $connection->enabled = filter_var($ctx->input('enabled', false), FILTER_VALIDATE_BOOLEAN);

        $retype = PanelConnectionBuilder::applySurface($connection, $type, $ctx);

        if ($type->credentialKind !== PanelTypeCatalog::KIND_TOKEN) {
            $url = rtrim(trim((string) $ctx->input('url')), '/');

            if ($url === '') {
                return ActionResult::make()->toast(__('admin-server.import.errors.required'), 'error');
            }

            if (!preg_match('~^https?://[^\s/]+~i', $url)) {
                return ActionResult::make()->toast(__('admin-server.import.errors.bad_url'), 'error');
            }
        }

        if ($retype !== []) {
            return ActionResult::make()->validationErrors(array_fill_keys(
                $retype,
                __('admin-server.import.errors.required'),
            ));
        }

        if (
            $id === 0
            && $type->credentialKind === PanelTypeCatalog::KIND_TOKEN
            && (string) $connection->client_key === ''
        ) {
            return ActionResult::make()->toast(__('admin-server.import.errors.required'), 'error');
        }

        $connection->save();

        return ActionResult::make()
            ->toast(__('admin-server.panel.saved'), 'success')
            ->closeSurface(PanelConnectionSurface::ID)
            ->reload('panel-connections');
    }
}
