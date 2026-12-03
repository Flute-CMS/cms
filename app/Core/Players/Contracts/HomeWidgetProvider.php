<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Contracts;

use Flute\Core\Players\Actor;
use Flute\Core\Players\Values\HomeWidget;

/**
 * Not the admin HomeWidgetProvider: same name, different contract; the two stay namespaced apart.
 */
interface HomeWidgetProvider
{
    /** @return list<HomeWidget> */
    public function widgets(Actor $actor): array;
}
