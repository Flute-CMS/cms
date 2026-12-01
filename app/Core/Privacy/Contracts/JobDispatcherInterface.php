<?php

declare(strict_types = 1);

namespace Flute\Core\Privacy\Contracts;

use Flute\Core\Queue\Contracts\JobInterface;

/**
 * Narrow dispatch seam for PrivacyService: QueueService is final, so tests use a fake of this interface.
 */
interface JobDispatcherInterface
{
    /**
     * @param class-string<JobInterface> $type
     * @param array<string, mixed> $payload
     */
    public function push(string $type, array $payload, int $delaySeconds = 0): int;
}
