<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Exceptions;

use RuntimeException;

/** The author writes faster than the site allows in this scope. The message is translated. */
final class ContentRateLimitedException extends RuntimeException
{
    public function __construct(
        public readonly int $seconds,
    ) {
        parent::__construct(__('moderation.gate.rate', ['seconds' => $seconds]));
    }
}
