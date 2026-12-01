<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation;

use RuntimeException;

/** The source, the item or the action is not this actor's to use. */
final class InboxDenied extends RuntimeException
{
}
