<?php

declare(strict_types = 1);

namespace Flute\Core\Servers\Contracts;

use Flute\Core\Database\Entities\Server;
use Flute\Core\Players\Actor;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Support\FluteRequest;

interface ServerQuickAction
{
    /** Null when the action does not apply to this server or this actor. */
    public function getAction(Server $server, Actor $actor): ?QuickAction;

    /**
     * Runs only for an actor allowed to manage this server.
     *
     * @return mixed An admin `ActionResult`, a message to toast, or nothing (the page reloads).
     */
    public function handle(Server $server, FluteRequest $request): mixed;
}
