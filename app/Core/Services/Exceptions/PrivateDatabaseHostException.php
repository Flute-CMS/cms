<?php

declare(strict_types = 1);

namespace Flute\Core\Services\Exceptions;

use RuntimeException;

/**
 * The address of a typed-in database is internal or does not resolve: the caller
 * asks the administrator to confirm it, then retries with the confirmation.
 */
final class PrivateDatabaseHostException extends RuntimeException
{
    public function __construct(
        public readonly string $host,
    ) {
        parent::__construct('The database host is not a public address.');
    }
}
