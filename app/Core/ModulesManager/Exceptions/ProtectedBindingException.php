<?php

declare(strict_types = 1);

namespace Flute\Core\ModulesManager\Exceptions;

use Exception;

/**
 * Thrown in debug when a module overrides a protected core binding; production logs instead.
 */
class ProtectedBindingException extends Exception
{
}
