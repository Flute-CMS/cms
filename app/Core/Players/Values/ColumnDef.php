<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Values;

final class ColumnDef
{
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $align = 'left',
        public readonly int $order = 100,
    ) {
    }
}
