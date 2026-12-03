<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\AboutSystem\Handlers;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Delivery\DeliveryCheck;
use Flute\Core\Delivery\ServerEnvironment;

final class RecheckDeliveryAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        DeliveryCheck::facts(ServerEnvironment::detect(request()->server->all()), refresh: true);

        return ActionResult::make()
            ->toast(__('delivery.rechecked'), 'success')
            ->location((string) url('/admin/about-system'));
    }
}
