<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Update\Handlers;

use Flute\Admin\Packages\Update\Support\CoreUpdate;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use FluteUpdateRunner;

/**
 * One turn of the steps before the switch, under the admin session and this web server's PHP: the opcache check
 * must see the opcache the site runs with. From the switch on, the page drives public/update.php instead.
 */
final class StepCoreUpdateAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $core = new CoreUpdate();
        if (in_array($core->journal()['phase'] ?? null, ['prepare', 'backup'], true)) {
            ignore_user_abort(true);
            FluteUpdateRunner::tick(\BASE_PATH);
        }

        // A turn every few seconds: one audit row each would bury the journal.
        return ActionResult::make()->withDedicatedAudit();
    }
}
