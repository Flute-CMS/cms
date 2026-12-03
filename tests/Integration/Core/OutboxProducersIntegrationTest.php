<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Cycle\Database\DatabaseInterface;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\BalanceHistory;
use Flute\Core\Database\Entities\User;
use Flute\Core\Queue\Jobs\DispatchDomainEventJob;
use Flute\Core\Queue\OutboxService;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** Outbox producers: domain-event rows commit with the money write and relayBatch() dispatches them (the kill -9 guarantee). */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class OutboxProducersIntegrationTest extends IntegrationTestCase
{
    public function test_append_shares_the_money_transaction_atomically(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();

        /** @var DatabaseInterface $db */
        $db = $app->get(DatabaseInterface::class);
        /** @var OutboxService $outbox */
        $outbox = $app->get(OutboxService::class);

        $prefix = (string) $db->getPrefix();
        $marker = 'phpunit_outbox_txn_' . bin2hex(random_bytes(6));
        $email = $marker . '@example.test';

        try {
            $user = new User();
            $user->name = 'PHPUnit Outbox Txn';
            $user->email = $email;
            $user->verified = true;
            $user->approved = true;
            $user->balance = 10.0;
            $user->save();

            $userId = (int) $user->id;

            $db->begin();
            $db->execute("UPDATE `{$prefix}users` SET `balance` = ? WHERE `id` = ?", [999.0, $userId]);
            $outbox->append($marker, [
                'queue_job' => DispatchDomainEventJob::class,
                'data' => ['event' => $marker, 'user_id' => $userId],
            ]);
            $db->rollback();

            self::assertSame(
                0,
                $this->outboxCount($db, $prefix, $marker),
                'append() inside a rolled-back txn must leave NO outbox row.',
            );
            self::assertSame(
                10.0,
                $this->balanceOf($db, $prefix, $userId),
                'the rolled-back balance write must not persist.',
            );

            $db->begin();
            $db->execute("UPDATE `{$prefix}users` SET `balance` = ? WHERE `id` = ?", [42.0, $userId]);
            $outbox->append($marker, [
                'queue_job' => DispatchDomainEventJob::class,
                'data' => ['event' => $marker, 'user_id' => $userId],
            ]);
            $db->commit();

            self::assertSame(
                1,
                $this->outboxCount($db, $prefix, $marker),
                'append() inside a committed txn must persist exactly one row.',
            );
            self::assertSame(42.0, $this->balanceOf($db, $prefix, $userId));

            $row = $db->query(
                "SELECT `dispatched_at` FROM `{$prefix}outbox_events` WHERE `event` = ?",
                [$marker],
            )->fetch();
            self::assertIsArray($row);
            self::assertNull($row['dispatched_at'], 'a freshly appended row must be undispatched.');
        } finally {
            $this->cleanup($db, $prefix, $marker, $email);
        }
    }

    public function test_admin_adjust_balance_producer_appends_an_outbox_row(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();

        /** @var DatabaseInterface $db */
        $db = $app->get(DatabaseInterface::class);
        $prefix = (string) $db->getPrefix();

        $email = 'phpunit_outbox_admin_' . bin2hex(random_bytes(8)) . '@example.test';
        $this->deleteUserByEmail($email);

        try {
            $user = new User();
            $user->name = 'PHPUnit Outbox Admin';
            $user->email = $email;
            $user->verified = true;
            $user->approved = true;
            $user->balance = 0.0;
            $user->save();

            $stored = User::query()->where('email', $email)->fetchOne();
            self::assertInstanceOf(User::class, $stored);
            $userId = (int) $stored->id;

            // The real money path: commits a balance write and its outbox row in one transaction.
            user()->adminAdjustBalance(25.0, $stored, 'admin', 'phpunit outbox');

            $rows = $db->query(
                "SELECT `payload`, `dispatched_at` FROM `{$prefix}outbox_events`
                     WHERE `event` = 'balance.admin_adjusted'
                       AND `payload` REGEXP ?",
                [self::jsonNumber('user_id', $userId)],
            )->fetchAll();

            self::assertCount(1, $rows, 'adminAdjustBalance must append exactly one outbox row.');
            self::assertNull($rows[0]['dispatched_at'], 'the producer row starts undispatched.');

            $payload = json_decode((string) $rows[0]['payload'], true);
            self::assertSame(DispatchDomainEventJob::class, $payload['queue_job'] ?? null);
            self::assertSame('balance.admin_adjusted', $payload['data']['event'] ?? null);
            self::assertSame(
                25.0,
                (float) ( $payload['data']['delta'] ?? 0 ),
                'delta must be the signed change, not the absolute.',
            );

            $reloaded = User::query()->where('id', $userId)->fetchOne();
            self::assertInstanceOf(User::class, $reloaded);
            self::assertSame(25.0, round((float) $reloaded->balance, 2));
        } finally {
            $this->deleteOutboxForUserEvent($db, $prefix, 'balance.admin_adjusted', $email);
            $this->deleteUserByEmail($email);
        }
    }

    public function test_relay_batch_dispatches_the_producer_row(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();

        // Sync queue runs the job inline, so the dispatched event is observable as a side effect.
        config()->set('queue.default', 'sync');

        /** @var DatabaseInterface $db */
        $db = $app->get(DatabaseInterface::class);
        /** @var OutboxService $outbox */
        $outbox = $app->get(OutboxService::class);
        $prefix = (string) $db->getPrefix();

        $marker = 'phpunit_outbox_relay_' . bin2hex(random_bytes(6));
        $fired = [];

        events()->addListener($marker, static function ($event) use (&$fired): void {
            $fired[] = $event;
        });

        // relayBatch() takes the 50 oldest undispatched rows, and other tests leave theirs
        // behind in the shared database. Inside a transaction that is rolled back, more
        // than a batch of such rows is added and all of them are hidden: this test sees
        // only its own row and leaves nothing.
        $db->begin();

        try {
            for ($i = 0; $i < 60; $i++) {
                $outbox->append($marker . '_foreign', ['data' => []]);
            }
            $db->execute("UPDATE `{$prefix}outbox_events` SET `dispatched_at` = NOW() WHERE `dispatched_at` IS NULL");

            $outbox->append($marker, [
                'queue_job' => DispatchDomainEventJob::class,
                'data' => ['event' => $marker, 'token' => $marker],
            ]);

            self::assertSame(1, $this->undispatchedCount($db, $prefix, $marker));

            $relayed = $outbox->relayBatch();
            self::assertSame(1, $relayed, 'relayBatch must process the pending row, and only it.');

            self::assertSame(0, $this->undispatchedCount($db, $prefix, $marker), 'the row must be marked dispatched.');
            self::assertSame(1, $this->outboxCount($db, $prefix, $marker));

            self::assertCount(1, $fired, 'relayBatch must dispatch the domain event via DispatchDomainEventJob.');
        } finally {
            $db->rollback();
        }
    }

    private function outboxCount(DatabaseInterface $db, string $prefix, string $event): int
    {
        $row = $db->query("SELECT COUNT(*) AS c FROM `{$prefix}outbox_events` WHERE `event` = ?", [$event])->fetch();

        return is_array($row) ? (int) ( $row['c'] ?? 0 ) : 0;
    }

    private function undispatchedCount(DatabaseInterface $db, string $prefix, string $event): int
    {
        $row = $db->query(
            "SELECT COUNT(*) AS c FROM `{$prefix}outbox_events` WHERE `event` = ? AND `dispatched_at` IS NULL",
            [$event],
        )->fetch();

        return is_array($row) ? (int) ( $row['c'] ?? 0 ) : 0;
    }

    private function balanceOf(DatabaseInterface $db, string $prefix, int $userId): float
    {
        $row = $db->query("SELECT `balance` FROM `{$prefix}users` WHERE `id` = ?", [$userId])->fetch();

        return is_array($row) ? round((float) ( $row['balance'] ?? 0 ), 2) : 0.0;
    }

    private function cleanup(DatabaseInterface $db, string $prefix, string $marker, string $email): void
    {
        $db->execute("DELETE FROM `{$prefix}outbox_events` WHERE `event` = ?", [$marker]);
        $this->deleteUserByEmail($email);
    }

    private function deleteOutboxForUserEvent(DatabaseInterface $db, string $prefix, string $event, string $email): void
    {
        $user = User::query()->where('email', $email)->fetchOne();
        if (!$user instanceof User) {
            return;
        }

        $db->execute(
            "DELETE FROM `{$prefix}outbox_events`
             WHERE `event` = ? AND `payload` REGEXP ?",
            [$event, self::jsonNumber('user_id', (int) $user->id)],
        );
    }

    private function deleteUserByEmail(string $email): void
    {
        $user = User::query()->where('email', $email)->fetchOne();
        if (!$user instanceof User) {
            return;
        }

        foreach (BalanceHistory::query()->where(['user_id' => $user->id])->fetchAll() as $entry) {
            if ($entry instanceof BalanceHistory) {
                $entry->delete();
            }
        }

        $user->delete();
    }
}
