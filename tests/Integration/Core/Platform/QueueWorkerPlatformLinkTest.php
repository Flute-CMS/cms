<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Platform;

use Flute\Core\Console\Command\QueueWorkCommand;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Platform\Storage\PlatformInstallationStore;
use Flute\Core\Queue\QueueService;
use Flute\Tests\Integration\Core\Platform\Fixtures\ReadsPlatformLinkJob;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class QueueWorkerPlatformLinkTest extends IntegrationTestCase
{
    private const INSTALLATION = 'inst-queue-worker-test';

    /** @var array<array-key, mixed> */
    private array $siteRows = [];

    protected static function ownedTables(): array
    {
        return ['queue_jobs'];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();

        // The test database is a copy of the dev site: its link row and its queued jobs are set aside.
        $this->siteRows = db()->select()->from('platform_installation')->fetchAll();
        ( new PlatformInstallationStore() )->clear();
        // The boot already read the copy's own link; the worker's store starts from the cleared table.
        app()->getContainer()->set(PlatformInstallationStore::class, new PlatformInstallationStore());
        $this->setAside('queue_jobs', [], 'available_at', '2999-01-01 00:00:00');
        ReadsPlatformLinkJob::$seen = [];
    }

    protected function tearDown(): void
    {
        ( new PlatformInstallationStore() )->clear();
        foreach ($this->siteRows as $row) {
            db()->insert('platform_installation')->values($row)->run();
        }
        parent::tearDown();
    }

    public function test_what_is_recorded_after_a_schema_refresh_in_the_same_job_is_saved(): void
    {
        $store = new PlatformInstallationStore();
        $store->saveBinding('', ['installation_token' => 'token', 'installation' => ['id' => self::INSTALLATION]]);
        app(DatabaseConnection::class)->forceRefreshSchema();

        $store->recordSync(null, null, 'recorded.after.refresh');

        self::assertSame('recorded.after.refresh', ( new PlatformInstallationStore() )->lastError());
    }

    public function test_a_job_after_another_process_linked_the_site_sees_the_link(): void
    {
        $worker = app(QueueWorkCommand::class);
        $queue = app(QueueService::class);

        // What the worker learnt before the link: at boot and in a job that started the connect.
        $store = app(PlatformInstallationStore::class);
        self::assertFalse($store->isActivated());
        $store->installUuid();
        $queue->push(ReadsPlatformLinkJob::class, []);
        self::assertTrue($this->runNext($worker));

        self::assertSame('linked', $this->connectElsewhere());

        $queue->push(ReadsPlatformLinkJob::class, ['sync' => true]);
        self::assertTrue($this->runNext($worker));

        self::assertSame(
            [['activated' => false, 'token' => null], ['activated' => true, 'token' => 'queue-token']],
            ReadsPlatformLinkJob::$seen,
        );
        $rows = db()->select('status', 'installation_id', 'last_sync_at')->from('platform_installation')->fetchAll();
        self::assertCount(1, $rows);
        self::assertSame('active', $rows[0]['status']);
        self::assertSame(self::INSTALLATION, $rows[0]['installation_id']);
        self::assertNotNull($rows[0]['last_sync_at']);
    }

    public function test_the_first_job_after_the_boot_sees_a_link_made_meanwhile(): void
    {
        $worker = app(QueueWorkCommand::class);
        self::assertFalse(app(PlatformInstallationStore::class)->isActivated());

        self::assertSame('linked', $this->connectElsewhere());

        app(QueueService::class)->push(ReadsPlatformLinkJob::class, []);
        self::assertTrue($this->runNext($worker));
        self::assertSame([['activated' => true, 'token' => 'queue-token']], ReadsPlatformLinkJob::$seen);
    }

    private function runNext(QueueWorkCommand $worker): bool
    {
        return (bool) ( new \ReflectionMethod($worker, 'runNext') )->invoke($worker);
    }

    private function connectElsewhere(): string
    {
        $process = proc_open(
            [PHP_BINARY, '-d', 'memory_limit=1G', __DIR__ . '/Fixtures/connect-site.php', self::INSTALLATION],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        self::assertIsResource($process);
        $out = trim((string) stream_get_contents($pipes[1])) ?: trim((string) stream_get_contents($pipes[2]));
        proc_close($process);

        return $out;
    }
}
