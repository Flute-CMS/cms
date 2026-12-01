<?php

declare(strict_types = 1);

namespace Flute\Core\Update\Exceptions;

use RuntimeException;

final class UpdateInProgressException extends RuntimeException
{
    public function __construct(
        public readonly string $phase,
    ) {
        parent::__construct('An engine update is already in progress (' . $phase . ').');
    }
}
