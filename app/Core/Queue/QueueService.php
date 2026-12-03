<?php

declare(strict_types = 1);

namespace Flute\Core\Queue;

use Flute\Core\Cache\Adapters\ApcuAdapterCacheDriver;
use Flute\Core\Cache\Adapters\ArrayAdapterCacheDriver;
use Flute\Core\ModulesManager\ModuleLicence;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\Privacy\Contracts\JobDispatcherInterface;
use Flute\Core\Queue\Contracts\JobInterface;
use Flute\Core\Resilience\Locks;
use Flute\Core\Support\RequestMemo;
use RuntimeException;

final class QueueService implements JobDispatcherInterface
{
    private const HEARTBEAT = 'queue.worker.heartbeat';

    private const UNLICENSED_RETRY = 600;

    public function __construct(
        private readonly DatabaseQueue $databaseQueue,
    ) {
    }

    /**
     * @param class-string<JobInterface> $type
     * @param array<string, mixed> $payload
     */
    public function push(string $type, array $payload, int $delaySeconds = 0): int
    {
        if (config('queue.default') === 'sync') {
            $this->runJob($type, $payload);

            return 0;
        }

        return $this->databaseQueue->push($type, $payload, $delaySeconds);
    }

    /**
     * Whether something takes jobs off the queue right now: `queue:work` or
     * the cron drain beat within the last 90 s. Screens that wait on a job
     * (module installs) run it inline instead when nothing does.
     */
    public function workerAlive(): bool
    {
        if (config('queue.default') === 'sync') {
            return true;
        }

        $beat = cache()->get(self::HEARTBEAT);

        return is_int($beat) && $beat > ( time() - 90 );
    }

    public function hasBackgroundConsumer(): bool
    {
        $cache = cache();
        if ($cache instanceof ArrayAdapterCacheDriver || $cache instanceof ApcuAdapterCacheDriver) {
            return false;
        }
        $beat = $cache->get(self::HEARTBEAT);

        return is_int($beat) && $beat > ( time() - 90 );
    }

    /**
     * @param class-string<JobInterface> $type
     * @param list<string> $keys
     * @param callable(list<string>): array<string, mixed> $payload
     */
    public function pushBackgroundOnce(string $type, string $key, array $keys, callable $payload): void
    {
        $lock = Locks::acquire($key . '.enqueue', 10);
        if ($lock === null) {
            return;
        }
        try {
            $cache = cache();
            $jobIds = [];
            foreach ($keys as $item) {
                $known = $cache->get($item . '.queued');
                if (is_int($known) && $known > 0) {
                    $jobIds[$item] = $known;
                }
            }
            $pending = $this->databaseQueue->pendingIds($type, array_values(array_unique($jobIds)));
            $missing = array_values(array_diff($keys, array_keys(array_intersect($jobIds, $pending))));
            if ($missing === []) {
                return;
            }
            $id = $this->databaseQueue->push($type, $payload($missing));
            foreach ($missing as $item) {
                $cache->set($item . '.queued', $id);
            }
        } finally {
            $lock->release();
        }
    }

    public function workOnce(): bool
    {
        $job = $this->databaseQueue->reserve();
        // A failed reservation must not advertise a working queue.
        $beat = cache()->get(self::HEARTBEAT);
        if (!is_int($beat) || $beat < ( time() - 30 )) {
            cache()->set(self::HEARTBEAT, time(), 300);
        }

        if ($job === null) {
            return false;
        }

        // A job of a module left off without a licence waits for the licence instead of spending its attempts.
        if (ModuleLicence::blocks($job['type'], app(ModuleManager::class)->getWithheld()->keys()->all())) {
            $this->databaseQueue->postpone((int) $job['id'], self::UNLICENSED_RETRY);

            return true;
        }

        try {
            $this->runJob($job['type'], $job['payload']);
            $this->databaseQueue->delete((int) $job['id']);
        } catch (\Throwable $e) {
            if (ModuleLicence::isLicenceError($e)) {
                $this->databaseQueue->postpone((int) $job['id'], self::UNLICENSED_RETRY);
                logs('queue')->warning(
                    'Queue job ' . $job['type'] . ' waits for its module licence: ' . $e->getMessage(),
                );

                return true;
            }
            $this->databaseQueue->release((int) $job['id'], $e->getMessage());
            throw $e;
        }

        return true;
    }

    /**
     * Bounded drain for installs without a supervised `queue:work`: the cron tick calls it, capped by count and time.
     * Running next to a live worker is safe: reserve() keeps every job single-consumer.
     *
     * @return int Jobs taken off the queue this call. Failed jobs count too:
     *             workOnce() has already released them for retry/dead-letter.
     */
    public function drainBatch(int $maxJobs = 25, int $maxSeconds = 20): int
    {
        if (!$this->databaseQueue->isReady()) {
            return 0;
        }

        $deadline = microtime(true) + max(1, $maxSeconds);
        $processed = 0;

        while ($processed < $maxJobs && microtime(true) < $deadline) {
            RequestMemo::flush();

            try {
                if (!$this->workOnce()) {
                    break;
                }
            } catch (\Throwable $e) {
                // One poison job must not stop the batch — it is already back
                // on the queue with a retry backoff (or dead-lettered).
                logs('queue')->error('Cron queue drain: job failed: ' . $e->getMessage(), ['exception' => $e]);
            }

            ++$processed;
        }

        return $processed;
    }

    /** @param array<string, mixed> $payload */
    private function runJob(string $type, array $payload): void
    {
        if (!class_exists($type)) {
            throw new RuntimeException("Queue job class {$type} not found.");
        }

        $job = app($type);
        if (!$job instanceof JobInterface) {
            throw new RuntimeException("Queue job {$type} must implement JobInterface.");
        }

        $job->handle($payload);
    }
}
