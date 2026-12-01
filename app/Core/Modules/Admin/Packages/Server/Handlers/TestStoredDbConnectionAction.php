<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Handlers;

use Flute\Admin\Packages\Server\Pages\ServerViewPage;
use Flute\Admin\Packages\Server\Support\DbConnectionProbe;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\DatabaseConnection;

/**
 * Re-tests a saved connection with its stored credentials; the form test only covers typed values.
 *
 * Per-record authorization runs upstream from the trusted `id`; the verdict is persisted for the health dot.
 */
final class TestStoredDbConnectionAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $connection = ( $id = (int) $ctx->input('id') ) > 0 ? DatabaseConnection::findByPK($id) : null;

        if (!$connection instanceof DatabaseConnection) {
            return ActionResult::make()->toast(__('admin-server.messages.connection_not_found'), 'error');
        }

        $result = ( new DbConnectionProbe() )->probeStored($connection);

        return ActionResult::make()
            ->toast(
                $result === true
                    ? __('admin-server.db.test.success')
                    : __('admin-server.db.test.failed') . ': ' . $result,
                $result === true ? 'success' : 'error',
            )
            ->reload(ServerViewPage::PLUGINS_ID);
    }
}
