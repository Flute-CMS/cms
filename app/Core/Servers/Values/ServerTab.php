<?php

declare(strict_types = 1);

namespace Flute\Core\Servers\Values;

final class ServerTab
{
    public function __construct(
        public readonly string $id,
        public readonly string $label,
        public readonly int $order = 100,
    ) {
    }
}
