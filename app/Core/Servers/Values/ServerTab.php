<?php

declare(strict_types = 1);

namespace Flute\Core\Servers\Values;

final class ServerTab
{
    /**
     * @param ?int $count how many records the tab holds for this server, shown beside its name; 0 folds the tab away with the other empty ones, null = not counted. Keep it to one cheap query
     */
    public function __construct(
        public readonly string $id,
        public readonly string $label,
        public readonly int $order = 100,
        public readonly ?int $count = null,
    ) {
    }
}
