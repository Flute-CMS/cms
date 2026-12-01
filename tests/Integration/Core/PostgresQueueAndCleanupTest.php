<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Cycle\Database\Config\DatabaseConfig;
use Cycle\Database\Config\Postgres\TcpConnectionConfig;
use Cycle\Database\Config\PostgresDriverConfig;
use Cycle\Database\DatabaseInterface;
use Cycle\Database\DatabaseManager;
use Cycle\Migrations\Capsule;
use Flute\Core\Queue\DatabaseQueue;
use Flute\Core\Queue\OutboxService;
use Flute\Core\Queue\QueueService;
use Flute\Core\Services\RetentionCleanupService;
use Flute\Tests\Support\IntegrationTestCase;
use PDO;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Needs a throwaway PostgreSQL: TEST_PGSQL_PORT (and TEST_PGSQL_HOST/USER/PASSWORD); skipped without it.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PostgresQueueAndCleanupTest extends IntegrationTestCase
{
    private const MIGRATIONS = [
        '20260702.000100_0_0_default_create_queue_jobs_table.php',
        '20260702.000200_0_0_default_create_outbox_events_table.php',
        '20260702.000300_0_0_default_create_audit_logs_table.php',
        '20260702.000400_0_0_default_create_dead_letter_jobs_table.php',
    ];

    public function test_queue_round_trip_and_dead_letter(): void
    {
        $this->bootApp();
        $db = $this->postgres();
        $queue = new DatabaseQueue($db);

        $id = $queue->push('Probe\\Job', ['a' => 1]);
        self::assertGreaterThan(0, $id);
        self::assertSame(['id' => $id, 'type' => 'Probe\\Job', 'payload' => ['a' => 1]], $queue->reserve());

        $queue->release($id, 'boom');
        self::assertSame(1, (int) $db->select('attempts')->from('queue_jobs')->where('id', $id)->run()->fetchColumn());

        $db->update('queue_jobs', ['attempts' => 5], ['id' => $id])->run();
        $queue->release($id, 'final');
        self::assertCount(0, $db->select()->from('queue_jobs'));
        self::assertCount(1, $db->select()->from('dead_letter_jobs')->where('last_error', 'final'));
    }

    public function test_outbox_relays_and_cleanup_trims_old_rows(): void
    {
        $this->bootApp();
        $db = $this->postgres();
        $outbox = new OutboxService($db, new QueueService(new DatabaseQueue($db)));

        $outbox->append('probe.event', ['x' => 1]);
        self::assertSame(1, $outbox->relayBatch());
        self::assertCount(0, $db->select()->from('outbox_events')->where('dispatched_at', null));

        $old = '2000-01-01 00:00:00';
        $db->insert('audit_logs')->values(['action' => 'probe', 'entity' => 'x', 'created_at' => $old])->run();
        $db
            ->insert('audit_logs')
            ->values(['action' => 'probe', 'entity' => 'x', 'created_at' => date('Y-m-d H:i:s')])
            ->run();
        $db->update('outbox_events', ['dispatched_at' => $old])->run();

        self::assertSame(2, ( new RetentionCleanupService($db) )->run());
        self::assertCount(1, $db->select()->from('audit_logs'));
        self::assertCount(0, $db->select()->from('outbox_events'));
    }

    private function postgres(): DatabaseInterface
    {
        $port = (int) self::testEnv('TEST_PGSQL_PORT');
        if ($port === 0) {
            self::markTestSkipped('TEST_PGSQL_PORT is not set.');
        }

        $host = self::testEnv('TEST_PGSQL_HOST', '127.0.0.1');
        $user = self::testEnv('TEST_PGSQL_USER', 'postgres');
        $password = self::testEnv('TEST_PGSQL_PASSWORD', '');
        $name = 'flute_pg_' . bin2hex(random_bytes(4));

        $admin = new PDO("pgsql:host={$host};port={$port};dbname=postgres", $user, $password);
        $admin->exec('CREATE DATABASE ' . $name);
        register_shutdown_function(static function () use ($admin, $name): void {
            $admin->exec('DROP DATABASE IF EXISTS ' . $name . ' WITH (FORCE)');
        });

        $db = ( new DatabaseManager(new DatabaseConfig([
            'default' => 'default',
            'databases' => ['default' => ['connection' => 'pg', 'prefix' => 'flute_']],
            'connections' => [
                'pg' => new PostgresDriverConfig(new TcpConnectionConfig($name, $host, $port, $user, $password)),
            ],
        ])) )->database();

        foreach (self::MIGRATIONS as $file) {
            require_once self::projectPath('app/Core/Database/Migrations/' . $file);
            preg_match(
                '/class (\w+)/',
                (string) file_get_contents(self::projectPath('app/Core/Database/Migrations/' . $file)),
                $m,
            );
            $class = 'Migration\\' . $m[1];
            ( new $class() )->withCapsule(new Capsule($db))->up();
        }

        return $db;
    }
}
