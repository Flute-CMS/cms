<?php

declare(strict_types = 1);

namespace Flute\Core\Surfaces\Attributes;

/**
 * Base for surface-marker attributes; SurfaceScanner collects them into the SurfaceRegistry.
 * Discovered by attribute scan like #[Route], not container tags.
 */
abstract class Surface
{
    public function __construct(
        public readonly int $order = 0,
        public readonly ?string $permission = null,
    ) {
    }

    abstract public function key(): string;
}
