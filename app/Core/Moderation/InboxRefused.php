<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation;

use RuntimeException;

/**
 * A source could not carry out the action and says why: the message is shown to the
 * moderator as it is, the record stays in its queue and nothing is written to its history.
 */
final class InboxRefused extends RuntimeException
{
}
