<?php

declare(strict_types = 1);

namespace Flute\Core\Queue;

use Cycle\Database\DatabaseInterface;
use DateTimeImmutable;
use Flute\Core\Queue\Contracts\JobInterface;

final class OutboxService
{
    private const MAX_ATTEMPTS = 5;

    private const ATTEMPTS_KEY = '_relay_attempts';

    public function __construct(
        private readonly DatabaseInterface $database,
        private readonly QueueService $queueService,
    ) {
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function append(string $event, array $payload): void
    {
        $this->database
            ->insert('outbox_events')
            ->values([
                'event' => $event,
                'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'created_at' => ( new DateTimeImmutable() )->format('Y-m-d H:i:s'),
                'dispatched_at' => null,
            ])
            ->run();
    }

    public function relayBatch(int $limit = 50): int
    {
        // One relay at a time: overlapping cron ticks would dispatch the same rows twice.
        // A DB advisory lock, released if the connection dies: a crashed relay never wedges the pipeline.
        if (!$this->acquireRelayLock()) {
            return 0;
        }

        try {
            $rows = $this->database
                ->select(['id', 'event', 'payload'])
                ->from('outbox_events')
                ->where('dispatched_at', null)
                ->orderBy('id')
                ->limit(max(1, $limit))
                ->fetchAll();

            $count = 0;
            foreach ($rows as $row) {
                if (!is_array($row) || !isset($row['id'], $row['event'])) {
                    continue;
                }

                $payload = json_decode((string) $row['payload'], true);
                if (!is_array($payload)) {
                    $payload = [];
                }

                try {
                    if (isset($payload['queue_job']) && is_string($payload['queue_job'])) {
                        if (!is_subclass_of($payload['queue_job'], JobInterface::class)) {
                            throw new \RuntimeException(
                                "Queue job {$payload['queue_job']} must implement JobInterface.",
                            );
                        }
                        $this->queueService->push($payload['queue_job'], $payload['data'] ?? []);
                    }
                } catch (\Throwable $e) {
                    // One bad row must not wedge every row behind it (in sync mode push()
                    // runs the job inline). Attempts live in the payload JSON — the table
                    // has no attempts column — and a row that keeps failing is parked.
                    if (!$this->recordFailure((int) $row['id'], $payload, $e)) {
                        continue;
                    }
                }

                $this->database->update(
                    'outbox_events',
                    ['dispatched_at' => ( new DateTimeImmutable() )->format('Y-m-d H:i:s')],
                    ['id' => (int) $row['id']],
                )->run();

                ++$count;
            }

            return $count;
        } finally {
            $this->releaseRelayLock();
        }
    }

    /**
     * @param array<string, mixed> $payload
     * @return bool true when the row is given up on and should be marked dispatched
     */
    private function recordFailure(int $id, array $payload, \Throwable $e): bool
    {
        $attempts = (int) ( $payload[self::ATTEMPTS_KEY] ?? 0 ) + 1;
        $giveUp = $attempts >= self::MAX_ATTEMPTS;

        logs('queue')->error(
            $giveUp
                ? "Outbox row {$id} failed {$attempts} times, giving up: " . $e->getMessage()
                : "Outbox row {$id} relay failed (attempt {$attempts}): " . $e->getMessage(),
            ['exception' => $e, 'outbox_id' => $id],
        );

        if (!$giveUp) {
            $payload[self::ATTEMPTS_KEY] = $attempts;
            $this->database->update(
                'outbox_events',
                ['payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)],
                ['id' => $id],
            )->run();
        }

        return $giveUp;
    }

    private function acquireRelayLock(): bool
    {
        $sql = $this->isPostgres()
            ? 'SELECT pg_try_advisory_lock(hashtext(?)) AS acquired'
            : 'SELECT GET_LOCK(MD5(CONCAT(DATABASE(), ?)), 0) AS acquired';
        $row = $this->database->query($sql, [$this->relayLockName()])->fetch();

        return is_array($row) && (int) ( $row['acquired'] ?? 0 ) === 1;
    }

    private function releaseRelayLock(): void
    {
        $this->database->query(
            $this->isPostgres()
                ? 'SELECT pg_advisory_unlock(hashtext(?))'
                : 'SELECT RELEASE_LOCK(MD5(CONCAT(DATABASE(), ?)))',
            [$this->relayLockName()],
        );
    }

    /**
     * MySQL named locks are server-wide and at most 64 characters: the queries lock on a digest of the database
     * name and this.
     */
    private function relayLockName(): string
    {
        return '.' . $this->tableName() . '.relay';
    }

    private function tableName(): string
    {
        return (string) $this->database->getPrefix() . 'outbox_events';
    }

    private function isPostgres(): bool
    {
        return $this->database->getDriver()->getType() === 'Postgres';
    }
}
