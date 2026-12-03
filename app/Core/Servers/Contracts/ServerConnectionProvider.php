<?php

declare(strict_types = 1);

namespace Flute\Core\Servers\Contracts;

use Flute\Core\Database\Entities\Server;
use Flute\Core\Servers\Values\ConnectionCard;
use Flute\Core\Servers\Values\Health;

/**
 * A data integration shown as a card on the server page. The module that consumes the data owns it; the server is only the attachment point.
 *
 * Register implementations with #[\Flute\Core\Surfaces\Attributes\ServerConnection].
 */
interface ServerConnectionProvider
{
    /**
     * Card for this server, or null when inapplicable (wrong game, module
     * feature off). Absence of a card is the correct "not for this server".
     */
    public function forServer(Server $server): ?ConnectionCard;

    public function health(Server $server): Health;
}
