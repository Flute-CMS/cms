<?php

declare(strict_types = 1);

namespace Flute\Core\Platform;

enum AiState: string
{
    case Ok = 'ok';
    case Warn = 'warn';
    case Exhausted = 'exhausted';
    case Unavailable = 'unavailable';
    case Frozen = 'frozen';
    case SubscriptionRequired = 'subscription_required';

    /** Whether a model call is refused before it is sent. */
    public function blocks(): bool
    {
        return $this !== self::Ok && $this !== self::Warn;
    }
}
