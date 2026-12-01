<?php

declare(strict_types = 1);

namespace Flute\Core\Ai\Speech;

use RuntimeException;

/** Why a recording came back without text; `reason` is one of the constants, the message is for the log. */
class SpeechFailed extends RuntimeException
{
    public const SUBSCRIPTION = 'subscription';

    public const QUOTA = 'quota';

    public const TOO_LARGE = 'too_large';

    public const UNSUPPORTED = 'unsupported';

    public const UNAVAILABLE = 'unavailable';

    public const CONSENT = 'consent';

    public function __construct(
        public readonly string $reason,
        string $message = '',
        public readonly ?string $resetsAt = null,
    ) {
        parent::__construct($message !== '' ? $message : $reason);
    }
}
