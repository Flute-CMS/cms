<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Action;

use RuntimeException;

/**
 * Unregistered action name; mapped to 404 so it looks like a missing route.
 */
final class ActionNotFoundException extends RuntimeException
{
    public function __construct(string $name)
    {
        parent::__construct(sprintf('Action "%s" is not registered.', $name));
    }
}
