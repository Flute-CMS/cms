<?php

declare(strict_types = 1);

namespace Flute\Core\Update\Exceptions;

use RuntimeException;

final class RestoreUnavailableException extends RuntimeException
{
    public function __construct(
        public readonly string $version,
    ) {
        parent::__construct('Version ' . $version . ' is not kept on this site, so it cannot be restored.');
    }
}
