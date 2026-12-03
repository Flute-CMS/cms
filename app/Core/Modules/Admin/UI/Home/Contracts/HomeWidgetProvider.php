<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Home\Contracts;

use Flute\Admin\UI\Home\HomeActor;
use Flute\Admin\UI\Home\HomeWidget;

/**
 * Contributes widgets to the admin home slot-host; modules declare providers via module.json `provides.home`.
 *
 * Not the same contract as Flute\Core\Players\Contracts\HomeWidgetProvider (incompatible signature, kept apart).
 */
interface HomeWidgetProvider
{
    /**
     * @return list<HomeWidget>
     */
    public function widgets(HomeActor $actor): array;
}
