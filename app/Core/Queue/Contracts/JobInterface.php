<?php

declare(strict_types = 1);

namespace Flute\Core\Queue\Contracts;

/**
 * A job that can run longer than `queue.retry_after` (default 90s) declares
 * `public const TIMEOUT = <seconds>;` — DatabaseQueue then holds its reservation
 * that long, so a second worker does not re-run it while it is still working.
 */
interface JobInterface
{
    /**
     * @param array<string, mixed> $payload
     */
    public function handle(array $payload): void;
}
