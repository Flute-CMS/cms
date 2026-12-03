<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Values;

final class HomeWidget
{
    /** @var callable(): bool|null */
    public $when;

    /** @var callable(): mixed */
    public $render;

    public function __construct(
        public readonly string $slot,
        public readonly string $id,
        callable $render,
        public readonly string $permission = '',
        public readonly int $priority = 100,
        ?callable $when = null,
    ) {
        $this->render = $render;
        $this->when = $when;
    }
}
