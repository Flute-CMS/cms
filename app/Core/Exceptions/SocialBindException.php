<?php

declare(strict_types = 1);

namespace Flute\Core\Exceptions;

use Exception;

/** Signing in with or binding a social account was refused; the message is translated and safe to show the user. */
class SocialBindException extends Exception
{
}
