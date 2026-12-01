<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Values;

/**
 * One "label — value" row of a user or player mini card.
 */
final class CardLine
{
    public function __construct(
        public readonly string $label,
        public readonly string $value,
        public readonly string $icon = '',
        public readonly ?string $url = null,
        public readonly int $order = 100,
        public readonly string $visibility = Audience::PUBLIC,
    ) {
    }
}
