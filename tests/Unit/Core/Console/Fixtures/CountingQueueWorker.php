<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Console\Fixtures;

use Flute\Core\Console\Command\QueueWorkCommand;

final class CountingQueueWorker extends QueueWorkCommand
{
    public int $jobsAsked = 0;

    protected function runNext(): bool
    {
        $this->jobsAsked++;

        return false;
    }
}
