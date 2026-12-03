<?php

declare(strict_types = 1);

namespace Flute\Core\Bots\Contracts;

use Flute\Core\Bots\Values\BotRequest;

/**
 * A command that may take longer than a platform waits (Discord: three seconds). Discord gets an
 * acknowledgement at once and the answer from the queue; other platforms are answered as usual.
 */
interface DefersReply
{
    /**
     * Null = answer at once (a form to show, a quick refusal); true or false = defer, the answer being
     * private (only the caller sees it) or not. Whether it is private is fixed when deferring.
     */
    public function defers(BotRequest $request): ?bool;
}
