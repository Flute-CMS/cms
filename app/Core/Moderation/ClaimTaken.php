<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation;

use RuntimeException;

/** Another moderator took the record first. */
final class ClaimTaken extends RuntimeException
{
    public function __construct(
        public readonly int $holderId,
    ) {
        parent::__construct('The record is already taken.');
    }
}
