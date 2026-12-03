<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Values;

final class IdentityRef
{
    public function __construct(
        public readonly string $type,
        public readonly string $value,
        public readonly array $meta = [],
    ) {
    }
}
