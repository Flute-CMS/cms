<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Handlers;

use Flute\Admin\Support\AdminAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Platform\Services\PlatformSyncService;

/**
 * Unbinds the installation and forgets the key, even offline: the platform call is best-effort.
 */
final class DisconnectFluteKeyAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        app(PlatformSyncService::class)->deactivate();

        config()->set('app.flute_key', '');
        config()->saveOne('app');

        ( new AdminAuditRecorder() )->record('admin.platform.disconnected', 'platform');

        return ActionResult::make()
            ->toast(__('admin-main-settings.flute_key.disconnected'), 'success')
            ->event(ConnectFluteKeyAction::EVENT, ['connected' => false])
            ->withDedicatedAudit();
    }
}
