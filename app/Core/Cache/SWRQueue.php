<?php

declare(strict_types = 1);

namespace Flute\Core\Cache;

use Flute\Core\Resilience\Locks;
use Throwable;

/**
 * Simple in-request queue for "stale-while-revalidate" tasks.
 * Tasks are executed after response is sent (see App::run()).
 */
final class SWRQueue
{
    /** @var array<string,callable> */
    private static array $tasks = [];

    private static bool $ran = false;

    /** @var array<string,int> */
    private static array $taskEpochs = [];

    public static function queue(string $id, callable $task): void
    {
        if (self::$ran) {
            return;
        }

        if (isset(self::$tasks[$id])) {
            return;
        }

        self::$tasks[$id] = $task;
        self::$taskEpochs[$id] = $GLOBALS['flute_cache_epoch'] ?? 0;
    }

    /**
     * Discard all queued tasks. Call this when cache is being
     * explicitly cleared so stale revalidation tasks won't
     * write outdated data back into the freshly cleared cache.
     */
    public static function flush(): void
    {
        self::clearQueuedTasks();
        self::$ran = false;
    }

    public static function hasTasks(): bool
    {
        return !empty(self::$tasks);
    }

    public static function run(int $limit = 25, int $maxTotalSeconds = 60, int $maxTaskSeconds = 30): void
    {
        if (self::$ran) {
            return;
        }

        self::$ran = true;

        if (empty(self::$tasks)) {
            return;
        }

        try {
            @ignore_user_abort(true);
            // Not in a worker on macOS: the timer is the process's, see WorkerRuntime::serve(). Not on the command
            // line either: the limit outlives this call and would kill the queue worker's next long job.
            $noTimer = defined('FLUTE_WORKER') && FLUTE_WORKER && PHP_OS_FAMILY === 'Darwin' || PHP_SAPI === 'cli';

            if (function_exists('set_time_limit') && !$noTimer) {
                @set_time_limit($maxTotalSeconds + 10);
            }

            $startedAt = microtime(true);
            $timings = [];

            $currentEpoch = $GLOBALS['flute_cache_epoch'] ?? 0;

            $count = 0;
            foreach (self::$tasks as $id => $task) {
                if ($count >= $limit) {
                    break;
                }

                $taskEpoch = self::$taskEpochs[$id] ?? 0;
                if ($taskEpoch < $currentEpoch) {
                    $count++;

                    continue;
                }

                $elapsed = microtime(true) - $startedAt;
                if ($elapsed >= $maxTotalSeconds) {
                    if (function_exists('logs')) {
                        logs()->warning('SWR queue: total time limit reached', [
                            'elapsed' => $elapsed,
                            'limit' => $maxTotalSeconds,
                            'remaining_tasks' => count(self::$tasks) - $count,
                        ]);
                    }

                    break;
                }

                // One lock per task: only the same task running elsewhere is skipped. A lock store that cannot
                // answer (null) does not stop revalidation.
                $lock = Locks::claim('swr.' . $id, $maxTotalSeconds + 10);
                if ($lock === false) {
                    $count++;

                    continue;
                }

                try {
                    $t0 = microtime(true);
                    $task();
                    $taskTime = microtime(true) - $t0;
                    $timings[$id] = $taskTime;

                    if ($taskTime > $maxTaskSeconds && function_exists('logs')) {
                        logs()->warning('SWR task exceeded time limit', [
                            'task' => $id,
                            'duration' => $taskTime,
                            'limit' => $maxTaskSeconds,
                        ]);
                    }
                } catch (Throwable $e) {
                    if (function_exists('logs')) {
                        logs()->warning($e);
                    }
                } finally {
                    $lock?->release();
                }

                $count++;
            }

            $total = microtime(true) - $startedAt;
            if ($total >= 0.2 && function_exists('logs')) {
                arsort($timings);
                logs()->info('SWR queue executed', [
                    'total_sec' => $total,
                    'tasks' => $count,
                    'slowest' => array_slice($timings, 0, 10, true),
                ]);
            }
        } finally {
            self::clearQueuedTasks();
        }
    }

    private static function clearQueuedTasks(): void
    {
        self::$tasks = [];
        self::$taskEpochs = [];
    }
}
