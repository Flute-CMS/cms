<?php

declare(strict_types = 1);

namespace Flute\Core\Servers\Values;

/**
 * One card on the server's Connections tab: what is connected, how healthy it is, and the one next action when it is not.
 */
final class ConnectionCard
{
    public function __construct(
        public readonly string $id,
        public readonly string $label,
        public readonly Health $health,
        public readonly string $statusText = '',
        public readonly string $icon = '',
        public readonly ?string $actionLabel = null,
        public readonly ?string $actionUrl = null,
        // A short state in the module's own words; null shows the generic health word.
        public readonly ?string $verdict = null,
    ) {
    }
}
