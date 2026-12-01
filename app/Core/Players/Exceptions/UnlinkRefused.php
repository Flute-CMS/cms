<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Exceptions;

use RuntimeException;

/**
 * A game identity was not unlinked. The message is a code: `not_linked` (not this account's game identity),
 * `sign_in` (it is the account's Steam sign-in), `last_login` (the account would be left with no way to sign in).
 */
final class UnlinkRefused extends RuntimeException
{
}
