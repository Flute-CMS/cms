<?php

declare(strict_types = 1);

namespace Flute\Core\Resilience;

use Closure;

/** A lock taken by {@see Locks::acquire()}. Let it expire, or give it back early. */
final class LockHandle
{
    private bool $released = false;

    /** @internal built by Locks only */
    public function __construct(
        public readonly string $name,
        private readonly Closure $release,
    ) {
    }

    /** Frees the lock if this handle still owns it; a lock that expired and was retaken is left alone. */
    public function release(): void
    {
        if (!$this->released) {
            $this->released = true;
            ( $this->release )();
        }
    }
}
