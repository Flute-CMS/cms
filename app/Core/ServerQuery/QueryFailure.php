<?php

declare(strict_types = 1);

namespace Flute\Core\ServerQuery;

use RuntimeException;

/** `reason` is one of the QueryResult::ERROR_* constants. */
final class QueryFailure extends RuntimeException
{
    public function __construct(
        public readonly string $reason,
        string $message = '',
    ) {
        parent::__construct($message !== '' ? $message : $reason);
    }

    public function toResult(): QueryResult
    {
        return QueryResult::failed($this->reason, $this->message !== $this->reason ? $this->message : null);
    }
}
