<?php

declare(strict_types = 1);

namespace Flute\Core\Servers\Exceptions;

use RuntimeException;

/** The server cannot run the action; nothing was queued. */
final class GameActionUnavailable extends RuntimeException
{
    public const NO_LINK = 'no_link';
    public const UNSUPPORTED_ACTION = 'unsupported_action';
    public const INVALID_ARGS = 'invalid_args';
    public const NO_IDENTITY = 'no_identity';

    public function __construct(
        public readonly string $reason,
        string $detail = '',
    ) {
        parent::__construct($detail !== '' ? $reason . ': ' . $detail : $reason);
    }
}
