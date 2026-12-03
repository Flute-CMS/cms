<?php

declare(strict_types = 1);

namespace Flute\Core\Services;

use Cycle\Database\DatabaseInterface;
use Cycle\Database\Injection\Parameter;
use DateTimeImmutable;
use Throwable;

/** Small batches so no lock on a hot table is held long. */
final class RetentionCleanupService
{
    private const BATCH_SIZE = 500;
    private const SECONDS_PER_TABLE = 5;
    private const RUN_MARKER_KEY = 'retention.cleanup.last_run';
    private const RUN_INTERVAL_SECONDS = 3600;

    public function __construct(
        private readonly DatabaseInterface $database,
    ) {
    }

    /** At most once an hour via a cache marker: the scheduler calls it on every tick. */
    public function runIfDue(): int
    {
        try {
            if (cache()->get(self::RUN_MARKER_KEY) !== null) {
                return 0;
            }

            cache()->set(self::RUN_MARKER_KEY, time(), self::RUN_INTERVAL_SECONDS);
        } catch (Throwable $e) {
            logs('cron')->warning('Retention cleanup skipped (cache marker unavailable): ' . $e->getMessage());

            return 0;
        }

        return $this->run();
    }

    /**
     * @return int Total number of deleted rows across all tables.
     */
    public function run(): int
    {
        $deleted = 0;

        $deleted += $this->deleteInBatches('audit_logs', [
            'created_at' => ['<' => $this->cutoff('retention.audit_days', 180)],
        ]);

        $deleted += $this->deleteInBatches(
            'outbox_events',
            [
                'dispatched_at' => ['!=' => null],
            ],
            [
                'dispatched_at' => ['<' => $this->cutoff('retention.outbox_days', 30)],
            ],
        );

        // queue_jobs has no terminal status (done jobs are deleted, exhausted ones dead-lettered):
        // only rows reserved long ago are safe to drop, their worker died mid-job.
        $deleted += $this->deleteInBatches(
            'queue_jobs',
            [
                'reserved_at' => ['!=' => null],
            ],
            [
                'reserved_at' => ['<' => $this->cutoff('retention.queue_days', 30)],
            ],
        );

        // Dead-lettered jobs keep their full JSON payload — a failed reset/
        // verification mail carries the recipient and the live token — so this
        // table must not grow forever in cleartext.
        $deleted += $this->deleteInBatches('dead_letter_jobs', [
            'failed_at' => ['<' => $this->cutoff('retention.dead_letter_days', 30)],
        ]);

        $deleted += $this->deleteInBatches('server_online_hours', [
            'hour_start' => ['<' => $this->cutoff('retention.server_history_days', 30)],
        ]);

        // The notification journal: refused requests are noise after two weeks, the
        // rest is the trail of a payment and lives as long as a dispute may.
        $deleted += $this->deleteInBatches('payment_webhook_events', [
            'state' => 'rejected',
            'received_at' => ['<' => $this->cutoff('retention.payment_rejected_days', 14)],
        ]);

        $deleted += $this->deleteInBatches('payment_webhook_events', [
            'received_at' => ['<' => $this->cutoff('retention.payment_events_days', 90)],
        ]);

        // Finished game-server deliveries are only read to investigate a problem;
        // pending and claimed rows are never touched.
        $deliveriesCutoff = $this->cutoff('retention.command_deliveries_days', 90);
        $deleted += $this->deleteInBatches(
            'command_deliveries',
            [
                'status' => ['IN' => new Parameter(['done', 'failed', 'expired'])],
            ],
            // Spelled out rather than COALESCE(updated_at, created_at), which no index can serve.
            [
                '@or' => [
                    ['updated_at' => ['<' => $deliveriesCutoff]],
                    ['updated_at' => null, 'created_at' => ['<' => $deliveriesCutoff]],
                ],
            ],
        );

        // Closed play sessions only; the lifetime totals in player_server_time are never trimmed.
        if ((int) config('retention.player_sessions_days', 90) > 0) {
            $deleted += $this->deleteInBatches(
                'player_sessions',
                [
                    'ended_at' => ['!=' => null],
                ],
                [
                    'ended_at' => ['<' => $this->cutoff('retention.player_sessions_days', 90)],
                ],
            );
        }

        if ((int) config('retention.player_daily_days', 400) > 0) {
            $deleted += $this->deleteInBatches('player_daily_time', [
                'day' => ['<' => substr($this->cutoff('retention.player_daily_days', 400), 0, 10)],
            ]);
        }

        if ((int) config('retention.notifications_days', 90) > 0) {
            $deleted += $this->deleteInBatches('notifications', [
                'viewed' => true,
                'created_at' => ['<' => $this->cutoff('retention.notifications_days', 90)],
            ]);
        }

        // An account that never comes back never reads its notices: a broadcast would stay a row per account forever.
        if ((int) config('retention.notifications_unread_days', 180) > 0) {
            $deleted += $this->deleteInBatches('notifications', [
                'viewed' => false,
                'created_at' => ['<' => $this->cutoff('retention.notifications_unread_days', 180)],
            ]);
        }

        $deleted += $this->deleteInBatches('buckets', [
            'expires_at' => ['<' => time()],
        ]);

        if ((int) config('legal.consent.cookie_log_days', 365) > 0) {
            $deleted += $this->deleteInBatches('cookie_consents', [
                'accepted_at' => ['<' => $this->cutoff('legal.consent.cookie_log_days', 365)],
            ]);
        }

        return $deleted;
    }

    /**
     * Ids first, then a delete by id: `DELETE … LIMIT` is MySQL-only and MySQL refuses `LIMIT` inside `IN (SELECT …)`.
     *
     * @param array<string, mixed> $where
     * @param array<string, mixed>|null $andWhere
     */
    private function deleteInBatches(string $table, array $where, ?array $andWhere = null): int
    {
        $total = 0;
        $until = microtime(true) + self::SECONDS_PER_TABLE;

        try {
            do {
                $query = $this->database->select('id')->from($table)->where($where)->limit(self::BATCH_SIZE);
                if ($andWhere !== null) {
                    $query->where($andWhere);
                }
                $ids = array_column($query->fetchAll(), 'id');

                if ($ids !== []) {
                    $total += $this->database->delete($table, ['id' => ['IN' => new Parameter($ids)]])->run();
                }
            } while (count($ids) === self::BATCH_SIZE && microtime(true) < $until);
        } catch (Throwable $e) {
            logs('cron')->warning('Retention cleanup batch failed: ' . $e->getMessage());
        }

        return $total;
    }

    private function cutoff(string $configKey, int $defaultDays): string
    {
        $days = max(1, (int) config($configKey, $defaultDays));

        return ( new DateTimeImmutable("-{$days} days") )->format('Y-m-d H:i:s');
    }
}
