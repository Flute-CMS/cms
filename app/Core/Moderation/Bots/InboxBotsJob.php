<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Bots;

use Flute\Core\Queue\Contracts\JobInterface;

/** Sends one announced queue record to the staff's messengers ({@see InboxBots::relay()}). */
final class InboxBotsJob implements JobInterface
{
    public function __construct(
        private readonly InboxBots $bots,
    ) {
    }

    public function handle(array $payload): void
    {
        $this->bots->deliver($payload);
    }
}
