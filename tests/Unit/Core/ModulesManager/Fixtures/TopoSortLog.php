<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\ModulesManager\Fixtures;

use Psr\Log\AbstractLogger;
use Stringable;

/**
 * Keeps what the module sorter logs, as "level: message".
 */
final class TopoSortLog extends AbstractLogger
{
    /** @var list<string> */
    public array $lines = [];

    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->lines[] = (string) $level . ': ' . $message;
    }
}
