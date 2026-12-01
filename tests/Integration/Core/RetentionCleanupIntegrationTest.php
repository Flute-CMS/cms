<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Cycle\Database\DatabaseInterface;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Services\RetentionCleanupService;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Expired rows are deleted in batches; fresh rows and undispatched outbox events are never touched.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class RetentionCleanupIntegrationTest extends IntegrationTestCase
{
    private const RUN_MARKER_KEY = 'retention.cleanup.last_run';

    public function test_run_deletes_only_rows_older_than_configured_thresholds(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();

        /** @var DatabaseInterface $db */
        $db = $app->get(DatabaseInterface::class);
        $prefix = (string) $db->getPrefix();
        $marker = 'phpunit_retention_' . bin2hex(random_bytes(6));

        self::assertSame(180, (int) config('retention.audit_days'), 'config/retention.php default must load.');
        self::assertSame(30, (int) config('retention.outbox_days'));
        self::assertSame(30, (int) config('retention.queue_days'));

        try {
            // audit_logs: one expired (200 days > 180), one fresh.
            $db->query("INSERT INTO `{$prefix}audit_logs` (`action`, `entity`, `created_at`) VALUES (?, ?, ?)", [
                $marker,
                'phpunit.retention',
                self::daysAgo(200),
            ]);
            $db->query("INSERT INTO `{$prefix}audit_logs` (`action`, `entity`, `created_at`) VALUES (?, ?, ?)", [
                $marker,
                'phpunit.retention',
                self::daysAgo(1),
            ]);

            // outbox_events: expired dispatched (deleted), fresh dispatched (kept)
            // and an OLD but undispatched event (must never be touched).
            $db->query(
                "INSERT INTO `{$prefix}outbox_events` (`event`, `payload`, `created_at`, `dispatched_at`) VALUES (?, ?, ?, ?)",
                [$marker, '{}', self::daysAgo(60), self::daysAgo(60)],
            );
            $db->query(
                "INSERT INTO `{$prefix}outbox_events` (`event`, `payload`, `created_at`, `dispatched_at`) VALUES (?, ?, ?, ?)",
                [$marker, '{}', self::daysAgo(1), self::daysAgo(1)],
            );
            $db->query(
                "INSERT INTO `{$prefix}outbox_events` (`event`, `payload`, `created_at`, `dispatched_at`) VALUES (?, ?, ?, NULL)",
                [$marker, '{}', self::daysAgo(60)],
            );

            // queue_jobs: abandoned reserved row (deleted) and an unreserved
            // pending row of the same age (kept — it is still dispatchable).
            $db->query(
                "INSERT INTO `{$prefix}queue_jobs` (`type`, `payload`, `attempts`, `available_at`, `reserved_at`, `created_at`)
                 VALUES (?, ?, 1, ?, ?, ?)",
                [$marker, '{}', self::daysAgo(60), self::daysAgo(60), self::daysAgo(60)],
            );
            $db->query(
                "INSERT INTO `{$prefix}queue_jobs` (`type`, `payload`, `attempts`, `available_at`, `reserved_at`, `created_at`)
                 VALUES (?, ?, 0, ?, NULL, ?)",
                [$marker, '{}', self::daysAgo(60), self::daysAgo(60)],
            );

            /** @var RetentionCleanupService $service */
            $service = $app->get(RetentionCleanupService::class);
            $deleted = $service->run();

            // The shared test database may hold other expired rows, so only a
            // lower bound is asserted: our 3 seeded expired rows must be gone.
            self::assertGreaterThanOrEqual(3, $deleted);

            self::assertSame(
                [self::daysAgo(1, false)],
                $this->fetchDates($db, "SELECT `created_at` FROM `{$prefix}audit_logs` WHERE `action` = ?", $marker),
                'Only the fresh audit_logs row may survive.',
            );

            $outboxLeft = $db->query(
                "SELECT `created_at`, `dispatched_at` FROM `{$prefix}outbox_events` WHERE `event` = ? ORDER BY `id`",
                [$marker],
            )->fetchAll();
            self::assertCount(2, $outboxLeft, 'Fresh dispatched + old undispatched outbox rows must survive.');
            self::assertNull($outboxLeft[1]['dispatched_at'], 'The undispatched event must never be deleted.');

            $queueLeft = $db->query(
                "SELECT `reserved_at` FROM `{$prefix}queue_jobs` WHERE `type` = ?",
                [$marker],
            )->fetchAll();
            self::assertCount(1, $queueLeft, 'Only the abandoned reserved job may be deleted.');
            self::assertNull($queueLeft[0]['reserved_at'], 'The pending (unreserved) job must survive.');
        } finally {
            $db->execute("DELETE FROM `{$prefix}audit_logs` WHERE `action` = ?", [$marker]);
            $db->execute("DELETE FROM `{$prefix}outbox_events` WHERE `event` = ?", [$marker]);
            $db->execute("DELETE FROM `{$prefix}queue_jobs` WHERE `type` = ?", [$marker]);
        }
    }

    public function test_read_notifications_go_after_their_term_and_unread_ones_after_theirs(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();

        /** @var DatabaseInterface $db */
        $db = $app->get(DatabaseInterface::class);
        $prefix = (string) $db->getPrefix();
        $marker = 'phpunit_retention_' . bin2hex(random_bytes(6));
        $userId = (int) ( $db->query("SELECT `id` FROM `{$prefix}users` ORDER BY `id` LIMIT 1")->fetch()['id'] ?? 0 );
        self::assertGreaterThan(0, $userId, 'The test database needs one account.');
        self::assertSame(90, (int) config('retention.notifications_days'));

        try {
            foreach ([[200, 0], [120, 1], [120, 0], [10, 1]] as [$days, $viewed]) {
                $db->query(
                    "INSERT INTO `{$prefix}notifications` (`title`, `content`, `type`, `viewed`, `user_id`, `created_at`)
                     VALUES (?, ?, ?, ?, ?, ?)",
                    [$marker, $days . ':' . $viewed, 'phpunit', $viewed, $userId, self::daysAgo($days)],
                );
            }

            $app->get(RetentionCleanupService::class)->run();

            $left = array_column(
                $db->query(
                    "SELECT `content` FROM `{$prefix}notifications` WHERE `title` = ? ORDER BY `id`",
                    [$marker],
                )->fetchAll(),
                'content',
            );
            self::assertSame(
                ['120:0', '10:1'],
                $left,
                'An old read one and a very old unread one go; a younger unread one and a fresh read one stay.',
            );
        } finally {
            $db->execute("DELETE FROM `{$prefix}notifications` WHERE `title` = ?", [$marker]);
        }
    }

    public function test_a_backlog_longer_than_ten_batches_is_cleared_in_one_run(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();

        /** @var DatabaseInterface $db */
        $db = $app->get(DatabaseInterface::class);
        $marker = 'phpunit_retention_' . bin2hex(random_bytes(6));

        try {
            $insert = $db->insert('audit_logs')->columns('action', 'entity', 'created_at');
            for ($i = 0; $i < 6000; $i++) {
                $insert->values([$marker, 'phpunit', self::daysAgo(200)]);
            }
            $insert->run();
            $db
                ->insert('buckets')
                ->columns('id', 'tokens', 'replenished_at', 'expires_at')
                ->values([
                    $marker . '_old',
                    1,
                    time() - 7200,
                    time() - 3600,
                ])
                ->values([$marker . '_live', 1, time(), time() + 3600])
                ->run();

            $app->get(RetentionCleanupService::class)->run();

            self::assertSame([], $db->select('id')->from('audit_logs')->where('action', $marker)->fetchAll());
            self::assertSame(
                [$marker . '_live'],
                array_column(
                    $db
                        ->select('id')
                        ->from('buckets')
                        ->where('id', 'LIKE', $marker . '%')
                        ->fetchAll(),
                    'id',
                ),
            );
        } finally {
            $db->delete('audit_logs', ['action' => $marker])->run();
            $db->delete('buckets', ['id' => ['LIKE' => $marker . '%']])->run();
        }
    }

    public function test_run_if_due_is_gated_by_its_cache_marker(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();

        /** @var RetentionCleanupService $service */
        $service = $app->get(RetentionCleanupService::class);

        cache()->delete(self::RUN_MARKER_KEY);

        try {
            $first = $service->runIfDue();
            self::assertGreaterThanOrEqual(0, $first, 'First call after marker reset must actually run.');
            self::assertNotNull(cache()->get(self::RUN_MARKER_KEY), 'A run must leave its marker behind.');

            self::assertSame(
                0,
                $service->runIfDue(),
                'A second call within the interval must be skipped by the marker.',
            );
        } finally {
            cache()->delete(self::RUN_MARKER_KEY);
        }
    }

    /**
     * @return array<int, string>
     */
    private function fetchDates(DatabaseInterface $db, string $query, string $marker): array
    {
        $dates = [];

        foreach ($db->query($query, [$marker])->fetchAll() as $row) {
            $dates[] = substr((string) $row['created_at'], 0, 10);
        }

        return $dates;
    }

    private static function daysAgo(int $days, bool $withTime = true): string
    {
        $moment = new \DateTimeImmutable("-{$days} days");

        return $moment->format($withTime ? 'Y-m-d H:i:s' : 'Y-m-d');
    }
}
