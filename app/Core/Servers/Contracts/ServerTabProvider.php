<?php

declare(strict_types = 1);

namespace Flute\Core\Servers\Contracts;

use Flute\Core\Database\Entities\Server;
use Flute\Core\Servers\Values\ServerTab;

interface ServerTabProvider
{
    /** Null when the tab has nothing to show for this server. */
    public function getTab(Server $server): ?ServerTab;

    /** @return mixed A rendered view (or anything castable to string) for the tab body. */
    public function render(Server $server): mixed;
}
