<?php

declare(strict_types = 1);

namespace Flute\Core\Scheduler;

use DateTimeImmutable;
use Flute\Core\Services\FileLockService;
use Flute\Core\Support\RequestMemo;
use Throwable;

/**
 * Core task scheduler. Core and modules register recurring tasks in `boot()`:
 *
 *     app(TaskScheduler::class)->add('example.expire-carts', [CartCleaner::class, 'run'])->hourly();
 *
 * `php flute cron:run` (crontab: every minute) calls {@see runDue()}. Each task
 * runs under its own non-blocking file lock — a slow task is skipped by the next
 * tick instead of stacking up, and never holds the other tasks back — inside its
 * own try/catch, so one failure cannot starve the rest. A run that dies outright
 * (fatal error, memory or time limit) is recorded as failed and runs after the
 * others from then on, so it cannot hold back the tasks behind it. A task marked
 * `last()` (a long poll) runs after both.
 *
 * ponytail: state is one small JSON file per task under storage/app/scheduler
 * (single cron host). Move it to a table if cron ever runs on several nodes.
 */
final class TaskScheduler
{
    /** A heartbeat older than this means cron is not configured or has stopped. */
    public const STALE_AFTER = 300;

    public const STATUS_OK = 'ok';
    public const STATUS_FAILED = 'failed';
    public const STATUS_SKIPPED = 'skipped';
    public const STATUS_RUNNING = 'running';

    private const DIED = 'The run did not finish: the process died (fatal error, memory or time limit).';

    /** @var array<string, ScheduledTask> */
    private array $tasks = [];

    private readonly string $dir;

    /** @var array{name: string, now: DateTimeImmutable, started: float}|null */
    private ?array $current = null;

    private bool $shutdownHooked = false;

    public function __construct(?string $dir = null)
    {
        $this->dir = rtrim($dir ?? storage_path('app/scheduler'), '/');
    }

    /** @param callable|class-string|array{class-string, string} $callback */
    public function add(string $name, callable|string|array $callback): ScheduledTask
    {
        return $this->tasks[$name] = new ScheduledTask($name, $callback);
    }

    /** @return array<string, ScheduledTask> */
    public function all(): array
    {
        return $this->tasks;
    }

    public function get(string $name): ?ScheduledTask
    {
        return $this->tasks[$name] ?? null;
    }

    /** @return array<string, string> task name => status, only for tasks that were due */
    public function runDue(?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable();
        $this->write('_heartbeat', ['at' => $now->format(DATE_ATOM)]);

        $due = [];
        $last = [];
        $crashed = [];
        foreach ($this->tasks as $name => $task) {
            $state = $this->settle($name);
            if ($task->isDue($now, $this->lastRunAt($name))) {
                if ($state['crashed'] ?? false) {
                    $crashed[$name] = $task;
                } elseif ($task->isLast()) {
                    $last[$name] = $task;
                } else {
                    $due[$name] = $task;
                }
            }
        }

        $results = [];
        foreach ($due + $crashed + $last as $name => $task) {
            $results[$name] = $this->run($task, $now, true);
        }

        return $results;
    }

    /** Run one task now (cron tick or the admin "run now" button). */
    public function run(ScheduledTask $task, ?DateTimeImmutable $now = null, bool $onlyIfDue = false): string
    {
        $now ??= new DateTimeImmutable();
        $lock = FileLockService::acquireLock($this->file($task->name, 'lock'));

        if ($lock === false) {
            return self::STATUS_SKIPPED;
        }

        // An overlapping tick may have run it since this one listed it as due.
        if ($onlyIfDue && !$task->isDue($now, $this->lastRunAt($task->name))) {
            FileLockService::releaseLock($lock);

            return self::STATUS_SKIPPED;
        }

        $started = microtime(true);
        $status = self::STATUS_OK;
        $error = null;

        $this->write($task->name, [
            'status' => self::STATUS_RUNNING,
            'started_at' => $now->format(DATE_ATOM),
        ] + $this->state($task->name));
        $this->current = ['name' => $task->name, 'now' => $now, 'started' => $started];
        $this->hookShutdown();

        try {
            $task->invoke();
        } catch (Throwable $e) {
            $status = self::STATUS_FAILED;
            $error = mb_substr($e->getMessage(), 0, 500);
            $this->log($task->name, $e);
        } finally {
            $this->write($task->name, [
                'last_run_at' => $now->format(DATE_ATOM),
                'duration_ms' => (int) round(( microtime(true) - $started ) * 1000),
                'status' => $status,
                'error' => $error,
            ]);
            $this->current = null;
            FileLockService::releaseLock($lock);
            RequestMemo::flush();
            self::releaseOrm();
        }

        return $status;
    }

    /** @return array<string, mixed> last_run_at, duration_ms, status, error (or `at` for the heartbeat) */
    public function state(string $name): array
    {
        $path = $this->file($name, 'json');
        $data = is_file($path) ? json_decode((string) @file_get_contents($path), true) : null;

        return is_array($data) ? $data : [];
    }

    public function isRunning(string $name): bool
    {
        return FileLockService::isLocked($this->file($name, 'lock'));
    }

    public function lastHeartbeat(): ?DateTimeImmutable
    {
        return self::date($this->state('_heartbeat')['at'] ?? null);
    }

    public function isCronStale(?DateTimeImmutable $now = null): bool
    {
        $beat = $this->lastHeartbeat();

        return (
            $beat === null
            || ( ( $now ?? new DateTimeImmutable() )->getTimestamp() - $beat->getTimestamp() ) > self::STALE_AFTER
        );
    }

    /**
     * A state still marked running with its lock free belongs to a process that died mid-run.
     *
     * @return array<string, mixed>
     */
    private function settle(string $name): array
    {
        $state = $this->state($name);
        if (( $state['status'] ?? null ) !== self::STATUS_RUNNING || $this->isRunning($name)) {
            return $state;
        }

        $this->recordCrash($name, (string) ( $state['started_at'] ?? '' ), self::DIED, null);

        return $this->state($name);
    }

    private function hookShutdown(): void
    {
        if ($this->shutdownHooked) {
            return;
        }

        $this->shutdownHooked = true;
        register_shutdown_function(function (): void {
            if ($this->current === null) {
                return;
            }

            $error = error_get_last();
            $message = $error !== null ? self::DIED . ' ' . $error['message'] : self::DIED;
            $this->recordCrash(
                $this->current['name'],
                $this->current['now']->format(DATE_ATOM),
                mb_substr($message, 0, 500),
                (int) round(( microtime(true) - $this->current['started'] ) * 1000),
            );
        });
    }

    private function recordCrash(string $name, string $startedAt, string $error, ?int $durationMs): void
    {
        $this->write($name, [
            'last_run_at' => $startedAt !== '' ? $startedAt : null,
            'duration_ms' => $durationMs,
            'status' => self::STATUS_FAILED,
            'error' => $error,
            'crashed' => true,
        ]);

        try {
            logs('cron')->critical("Scheduled task '{$name}' crashed: " . $error);
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause
            // No logger (bare unit test) — the crash is still recorded in the task state.
        }
    }

    private static function releaseOrm(): void
    {
        try {
            orm_release();
            gc_collect_cycles();
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — no database (a bare unit test): nothing was kept.
        }
    }

    private function lastRunAt(string $name): ?DateTimeImmutable
    {
        return self::date($this->state($name)['last_run_at'] ?? null);
    }

    private static function date(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value) || $value === '') {
            return null;
        }

        return DateTimeImmutable::createFromFormat(DATE_ATOM, $value) ?: null;
    }

    /** @param array<string, mixed> $data */
    private function write(string $name, array $data): void
    {
        if (!is_dir($this->dir)) {
            @mkdir($this->dir, 0o775, true);
        }

        @file_put_contents($this->file($name, 'json'), json_encode($data), LOCK_EX);
    }

    private function file(string $name, string $ext): string
    {
        return $this->dir . '/' . (string) preg_replace('/[^A-Za-z0-9._-]/', '_', $name) . '.' . $ext;
    }

    private function log(string $name, Throwable $e): void
    {
        try {
            logs('cron')->error("Scheduled task '{$name}' failed: " . $e->getMessage(), ['exception' => $e]);
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause
            // No logger (bare unit test) — the failure is still recorded in the task state.
        }
    }
}
