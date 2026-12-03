<?php

declare(strict_types = 1);

namespace Flute\Core\ModulesManager\Exceptions;

use RuntimeException;

/**
 * A module update failed after it changed data that no migration can take back; the previous version is recorded again.
 */
final class ModuleUpdateNotUndoneException extends RuntimeException
{
}
