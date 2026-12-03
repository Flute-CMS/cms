<?php

declare(strict_types = 1);

namespace Flute\Core\Exceptions;

use RuntimeException;

/** The account's sign-ins were ended (or its password changed) after the request checked them. */
class AccessChangedException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The account\'s sign-ins changed while this request was checking them; sign in again.');
    }
}
