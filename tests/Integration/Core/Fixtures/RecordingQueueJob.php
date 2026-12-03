<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Fixtures;

use Flute\Core\Queue\Contracts\JobInterface;
use RuntimeException;

/**
 * Queue job fixture: records each handled payload in static state; throws on a 'fail' payload (poison job).
 */
final class RecordingQueueJob implements JobInterface
{
    /** @var array<int, array<string, mixed>> */
    public static array $handled = [];

    public function handle(array $payload): void
    {
        if (!empty($payload['fail'])) {
            throw new RuntimeException('RecordingQueueJob forced failure (phpunit).');
        }

        self::$handled[] = $payload;
    }
}
