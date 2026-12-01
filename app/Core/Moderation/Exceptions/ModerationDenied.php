<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Exceptions;

use RuntimeException;

/** A moderation call the core refused; the message is a short reason code, not text for the user. */
final class ModerationDenied extends RuntimeException
{
}
