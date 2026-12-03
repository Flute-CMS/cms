<?php

declare(strict_types = 1);

namespace Flute\Core\Exceptions;

use RuntimeException;

/**
 * Thrown when a destructive action needs a fresh step-up (password or 2FA) outside the elevation window.
 *
 * Only raised when config('auth.step_up_enabled') is true; the HTTP layer maps it to a 403 with an elevation hint.
 */
final class ElevationRequiredException extends RuntimeException
{
    /** @param string|null $reason what is being changed, shown in the sudo prompt */
    public function __construct(
        string $message = 'Re-confirmation required for this action.',
        public readonly ?string $reason = null,
    ) {
        parent::__construct($message);
    }
}
