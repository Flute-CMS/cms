<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Action;

use RuntimeException;

/**
 * Unauthorized action; mapped to 403.
 */
final class ActionUnauthorizedException extends RuntimeException
{
    public function __construct(string $name)
    {
        parent::__construct(sprintf('Not authorized to run action "%s".', $name));
    }
}
