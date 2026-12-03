<?php

declare(strict_types = 1);

namespace Flute\Core\Queue;

use Cycle\Database\DatabaseInterface;
use Cycle\Database\Injection\Expression;
use Cycle\Database\Injection\Parameter;
use Flute\Core\Support\ElapsedTime;

final class DatabaseQueue
{
    private const MAX_ATTEMPTS = 5;

    /**
     * Cached probe for FOR UPDATE SKIP LOCKED; null until probed. Unsupported engines use plain FOR UPDATE.
     */
    private ?bool $supportsSkipLocked = null;

    public function __construct(
        private readonly DatabaseInterface $database,
    ) {
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function push(string $type, array $payload, int $delaySeconds = 0): int
    {
        $availableAt = ElapsedTime::shift(new \DateTimeImmutable(), max(0, $delaySeconds));

        return (int) $this->database
            ->insert('queue_jobs')
            ->values([
                'type' => $type,
                'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'attempts' => 0,
                'available_at' => $availableAt->format('Y-m-d H:i:s'),
                'reserved_at' => null,
                'created_at' => ( new \DateTimeImmutable() )->format('Y-m-d H:i:s'),
            ])
            ->run();
    }

    /**
     * @return array{id:int,type:string,payload:array<string,mixed>}|null
     */
    public function reserve(): ?array
    {
        $now = ( new \DateTimeImmutable() )->format('Y-m-d H:i:s');

        // Visibility timeout: a reservation older than retry_after is abandoned (the worker crashed before release()).
        $retryAfter = max(1, (int) ( function_exists('config') ? config('queue.retry_after', 90) : 90 ));
        $staleCutoff = ElapsedTime::shift(new \DateTimeImmutable(), -$retryAfter)->format('Y-m-d H:i:s');

        $this->database->begin();

        try {
            $lockClause = 'FOR UPDATE' . ( $this->supportsSkipLocked() ? ' SKIP LOCKED' : '' );
            $q = $this->database->getDriver()->getQueryCompiler()->quoteIdentifier(...);
            $row = $this->database
                ->query(
                    sprintf(
                        'SELECT %1$s, %2$s, %3$s, %4$s FROM %5$s WHERE (%6$s IS NULL OR %6$s < ?) AND %7$s <= ? ORDER BY %1$s ASC LIMIT 1 %8$s',
                        $q('id'),
                        $q('type'),
                        $q('payload'),
                        $q('attempts'),
                        $q($this->database->getPrefix() . 'queue_jobs'),
                        $q('reserved_at'),
                        $q('available_at'),
                        $lockClause,
                    ),
                    [$staleCutoff, $now],
                )
                ->fetch();

            if (!is_array($row) || !isset($row['id'])) {
                $this->database->rollback();

                return null;
            }

            // A job declaring a longer TIMEOUT gets its reserved_at written forward, so the
            // stale check above (reserved_at < now - retry_after) fires only after its lease.
            $leaseExtra = self::leaseSeconds((string) $row['type'], $retryAfter) - $retryAfter;
            $reservedAt = ElapsedTime::shift(new \DateTimeImmutable(), $leaseExtra)->format('Y-m-d H:i:s');

            $this->database->update(
                'queue_jobs',
                [
                    'reserved_at' => $reservedAt,
                    'attempts' => new Expression('attempts + 1'),
                ],
                ['id' => (int) $row['id']],
            )->run();

            $this->database->commit();

            if ((int) ( $row['attempts'] ?? 0 ) >= self::MAX_ATTEMPTS) {
                // Reclaimed a job that keeps killing its worker — dead-letter it
                // instead of crash-looping forever.
                $this->moveToDeadLetter((int) $row['id'], 'reservation timed out (worker presumed crashed)');
                logs('queue')->error('Queue job moved to dead_letter_jobs table', [
                    'id' => (int) $row['id'],
                    'error' => 'reservation timed out (worker presumed crashed)',
                ]);

                return null;
            }

            $payload = json_decode((string) $row['payload'], true);

            return [
                'id' => (int) $row['id'],
                'type' => (string) $row['type'],
                'payload' => is_array($payload) ? $payload : [],
            ];
        } catch (\Throwable $e) {
            $this->database->rollback();
            throw $e;
        }
    }

    /** Reservation lease for a job type: retry_after, or the job's declared TIMEOUT when longer. */
    public static function leaseSeconds(string $type, int $retryAfter): int
    {
        try {
            $timeout = class_exists($type) && defined($type . '::TIMEOUT') ? (int) constant($type . '::TIMEOUT') : 0;
        } catch (\Throwable) {
            // A class whose file refuses to load (an unlicensed module) must not keep every reservation failing.
            $timeout = 0;
        }

        return max($retryAfter, $timeout);
    }

    public function isReady(): bool
    {
        try {
            return $this->database->hasTable('queue_jobs');
        } catch (\Throwable) {
            return false;
        }
    }

    public function delete(int $id): void
    {
        $this->database->delete('queue_jobs', ['id' => $id])->run();
    }

    /**
     * @param list<int> $ids
     * @return list<int>
     */
    public function pendingIds(string $type, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $rows = $this->database
            ->select('id')
            ->from('queue_jobs')
            ->where('type', $type)
            ->where('id', 'IN', new Parameter($ids))
            ->fetchAll();

        return array_map(intval(...), array_column($rows, 'id'));
    }

    /** Back on the queue after $seconds, the attempt reserve() counted handed back. */
    public function postpone(int $id, int $seconds): void
    {
        $this->database->update(
            'queue_jobs',
            [
                'reserved_at' => null,
                'available_at' => ElapsedTime::shift(new \DateTimeImmutable(), $seconds)->format('Y-m-d H:i:s'),
                'attempts' => new Expression('attempts - 1'),
            ],
            ['id' => $id],
        )->run();
    }

    public function release(int $id, string $error): void
    {
        $row = $this->database
            ->select('attempts')
            ->from('queue_jobs')
            ->where('id', $id)
            ->run()
            ->fetch();
        $attempts = is_array($row) ? (int) ( $row['attempts'] ?? 0 ) : self::MAX_ATTEMPTS;

        if ($attempts >= self::MAX_ATTEMPTS) {
            $this->moveToDeadLetter($id, $error);
            logs('queue')->error('Queue job moved to dead_letter_jobs table', ['id' => $id, 'error' => $error]);

            return;
        }

        $retryAt = ElapsedTime::shift(new \DateTimeImmutable(), min(300, (int) 2 ** $attempts));
        $this->database->update(
            'queue_jobs',
            ['reserved_at' => null, 'available_at' => $retryAt->format('Y-m-d H:i:s')],
            ['id' => $id],
        )->run();
    }

    /**
     * Moves an exhausted job to dead_letter_jobs in one transaction; a plain delete if that table is missing.
     */
    private function moveToDeadLetter(int $id, string $error): void
    {
        $now = ( new \DateTimeImmutable() )->format('Y-m-d H:i:s');

        try {
            $job = $this->database
                ->select(['type', 'payload', 'attempts', 'created_at'])
                ->from('queue_jobs')
                ->where('id', $id)
                ->run()
                ->fetch();

            $this->database->begin();

            try {
                if (is_array($job) && isset($job['type'])) {
                    $this->database
                        ->insert('dead_letter_jobs')
                        ->values([
                            'type' => (string) $job['type'],
                            'payload' => (string) ( $job['payload'] ?? '{}' ),
                            'attempts' => (int) ( $job['attempts'] ?? self::MAX_ATTEMPTS ),
                            'last_error' => $error,
                            'failed_at' => $now,
                            'created_at' => (string) ( $job['created_at'] ?? $now ),
                        ])
                        ->run();
                }

                $this->database->delete('queue_jobs', ['id' => $id])->run();
                $this->database->commit();

                return;
            } catch (\Throwable $e) {
                $this->database->rollback();
                throw $e;
            }
        } catch (\Throwable $e) {
            // DLQ table missing or insert failed: never leave the job reserved
            // and blocking the queue. Fall back to the legacy inline delete.
            logs('queue')->warning('Dead-letter move failed, deleting job inline', [
                'id' => $id,
                'error' => $e->getMessage(),
            ]);
            $this->database->delete('queue_jobs', ['id' => $id])->run();
        }
    }

    private function supportsSkipLocked(): bool
    {
        if ($this->supportsSkipLocked !== null) {
            return $this->supportsSkipLocked;
        }

        try {
            $row = $this->database->query('SELECT VERSION() AS v')->fetch();
            $version = is_array($row) ? (string) ( $row['v'] ?? '' ) : '';

            $this->supportsSkipLocked = self::engineSupportsSkipLocked($version);
        } catch (\Throwable) {
            $this->supportsSkipLocked = false;
        }

        return $this->supportsSkipLocked;
    }

    public static function engineSupportsSkipLocked(string $version): bool
    {
        if (!preg_match('/(\d+)\.(\d+)/', $version, $m)) {
            return false;
        }

        $major = (int) $m[1];
        $minor = (int) $m[2];

        if (stripos($version, 'mariadb') !== false) {
            return $major > 10 || $major === 10 && $minor >= 6;
        }

        // Plain MySQL (no MariaDB marker): SKIP LOCKED since 8.0.
        return $major >= 8;
    }
}
