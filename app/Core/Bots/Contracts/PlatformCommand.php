<?php

declare(strict_types = 1);

namespace Flute\Core\Bots\Contracts;

/**
 * A command that makes sense on some platforms only (linking a Discord account means nothing in Telegram):
 * elsewhere it is neither listed, nor in /help, nor run.
 */
interface PlatformCommand
{
    /** @return list<string> `BotRequest::TELEGRAM`, `BotRequest::DISCORD` */
    public function platforms(): array;
}
