<?php

declare(strict_types = 1);

namespace Flute\Core\Webhooks;

/**
 * How an event reads to a person: what a delivery format that carries a message
 * instead of the raw JSON (a chat webhook) is built from.
 */
final class WebhookCard
{
    public const INFO = 'info';

    public const SUCCESS = 'success';

    public const DANGER = 'danger';

    /**
     * @param array<string, string> $fields label => value
     */
    public function __construct(
        public readonly string $title,
        public readonly string $text = '',
        public readonly ?string $url = null,
        public readonly array $fields = [],
        public readonly string $tone = self::INFO,
    ) {
    }
}
