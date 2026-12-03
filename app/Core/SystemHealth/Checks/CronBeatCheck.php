<?php

declare(strict_types = 1);

namespace Flute\Core\SystemHealth\Checks;

use Flute\Core\Scheduler\TaskScheduler;
use Flute\Core\SystemHealth\Contracts\HealthProbe;
use Flute\Core\SystemHealth\HealthResult;

final class CronBeatCheck implements HealthProbe
{
    public function __construct(
        private readonly TaskScheduler $tasks,
    ) {
    }

    public function key(): string
    {
        return 'scheduler.cron';
    }

    public function check(): HealthResult
    {
        if (!$this->tasks->isCronStale()) {
            return HealthResult::ok('', ['reason' => 'ok']);
        }

        $beat = $this->tasks->lastHeartbeat();

        return HealthResult::warn($beat === null ? 'cron has never run' : 'cron stopped', [
            'reason' => $beat === null ? 'never' : 'stale',
            'time' => $beat?->format('d.m.Y H:i'),
            'command' => self::crontab(),
        ]);
    }

    public static function crontab(): string
    {
        return '* * * * * cd ' . rtrim(BASE_PATH, '/') . ' && php flute cron:run >> /dev/null 2>&1';
    }
}
