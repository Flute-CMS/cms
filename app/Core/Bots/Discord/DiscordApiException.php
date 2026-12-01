<?php

declare(strict_types = 1);

namespace Flute\Core\Bots\Discord;

use RuntimeException;

/**
 * A failed Discord API call, sorted into what the admin can act on:
 * `token` (no token, or Discord does not accept it), `network` (Discord could
 * not be reached), `api` (Discord refused the request: the message says why).
 */
final class DiscordApiException extends RuntimeException
{
    public const TOKEN = 'token';

    public const NETWORK = 'network';

    public const API = 'api';

    public function __construct(
        public readonly string $reason,
        string $description = '',
        public readonly int $status = 0,
        /** Seconds Discord asked to wait before the next call (429); null = it did not say. */
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($description !== '' ? $description : $reason);
    }
}
