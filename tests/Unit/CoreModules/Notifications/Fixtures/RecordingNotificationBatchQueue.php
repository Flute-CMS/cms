<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Notifications\Fixtures;

use Flute\Core\Modules\Notifications\Services\NotificationBatchQueue;

final class RecordingNotificationBatchQueue extends NotificationBatchQueue
{
    /** @var list<array<string, mixed>> */
    public array $pushedPayloads = [];

    public function __construct(
        private readonly bool $available,
    ) {
    }

    protected function queueIsAvailable(): bool
    {
        return $this->available;
    }

    protected function push(array $payload): void
    {
        $this->pushedPayloads[] = $payload;
    }
}
