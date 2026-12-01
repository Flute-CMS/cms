<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications\Telegram;

use RuntimeException;

/**
 * A failed Bot API call by reason: `token` (unknown token), `network` (unreachable), `api` (any other answer).
 */
final class TelegramApiException extends RuntimeException
{
    public const TOKEN = 'token';

    public const NETWORK = 'network';

    public const API = 'api';

    public function __construct(
        public readonly string $reason,
        string $description = '',
        public readonly int $status = 0,
        /** Seconds the Bot API asked to wait before the next call (429, `parameters.retry_after`); null = it did not say. */
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($description !== '' ? $description : $reason);
    }

    public static function fromResponse(int $status, string $description, ?int $retryAfter = null): self
    {
        // 401 Unauthorized = unknown/revoked token; 404 = a token that is not even token-shaped.
        return new self(
            in_array($status, [401, 404], true) ? self::TOKEN : self::API,
            $description,
            $status,
            $retryAfter,
        );
    }
}
