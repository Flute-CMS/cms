<?php

declare(strict_types = 1);

namespace Flute\Core\Update\Exceptions;

use RuntimeException;
use Throwable;

final class ReleaseVerificationException extends RuntimeException
{
    /** @param string $reason stable machine code, reported to the platform */
    public function __construct(
        public readonly string $reason,
        string $message,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
