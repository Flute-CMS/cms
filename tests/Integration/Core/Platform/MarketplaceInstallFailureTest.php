<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Platform;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\ModulesManager\ModuleInstallRunner;
use Flute\Core\Platform\Client\PlatformClient;
use Flute\Core\Platform\Exceptions\PlatformException;
use Flute\Core\Platform\Storage\PlatformInstallationStore;
use Flute\Core\Platform\Update\PlatformUpdaterService;
use Flute\Core\Queue\Jobs\InstallMarketplaceModuleJob;
use Flute\Core\Queue\QueueService;
use Flute\Tests\Integration\Core\Platform\Fixtures\ThrowingUpdater;
use Flute\Tests\Support\IntegrationTestCase;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class MarketplaceInstallFailureTest extends IntegrationTestCase
{
    private const SLUG = 'zzfailing';

    /** @var array<array-key, mixed> */
    private array $siteRows = [];

    private MockHandler $platform;

    private string $records = '';

    protected static function ownedTables(): array
    {
        return ['queue_jobs'];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();

        $this->siteRows = db()->select()->from('platform_installation')->fetchAll();
        $store = new PlatformInstallationStore();
        $store->clear();
        $store->saveBinding('', ['installation_token' => 'install-token', 'installation' => ['id' => 'inst-fail']]);
        $container = app()->getContainer();
        $container->set(PlatformInstallationStore::class, $store);
        $this->platform = new MockHandler();
        $container->set(
            PlatformClient::class,
            new PlatformClient(
                new Client(['handler' => $this->platform, 'http_errors' => false]),
                static fn(int $ms) => null,
                'https://platform.test',
            ),
        );
        $this->setAside('queue_jobs', [], 'available_at', '2999-01-01 00:00:00');
        $this->records = (string) tempnam(sys_get_temp_dir(), 'flute-installs');
        ModuleInstallRunner::keepIn($this->records);
    }

    protected function tearDown(): void
    {
        ModuleInstallRunner::keepIn(null);
        @unlink($this->records);
        ( new PlatformInstallationStore() )->clear();
        foreach ($this->siteRows as $row) {
            db()->insert('platform_installation')->values($row)->run();
        }
        parent::tearDown();
    }

    public function test_an_unreachable_platform_fails_the_install_at_once_with_the_reason(): void
    {
        $request = new Request('POST', 'https://platform.test/v2/resolve');
        $this->platform->append(...array_fill(0, 3, new ConnectException('cURL error 7', $request)));

        $this->work();

        self::assertSame(
            ['state' => ModuleInstallRunner::FAILED, 'error' => __('admin-marketplace.errors.unreachable')],
            ModuleInstallRunner::state(self::SLUG),
        );
    }

    public function test_a_known_platform_refusal_is_read_in_the_admins_words(): void
    {
        $this->platform->append(
            new Response(
                403,
                [],
                (string) json_encode([
                    'code' => 'release.download_denied',
                    'message' => 'installation may not download this version',
                ]),
            ),
        );

        $this->work();

        self::assertSame(
            __('admin-marketplace.errors.release_download_denied'),
            ModuleInstallRunner::state(self::SLUG)['error'],
        );
        self::assertStringNotContainsString('installation may not', ModuleInstallRunner::state(self::SLUG)['error']);
    }

    public function test_an_unexpected_failure_is_marked_failed_and_not_retried(): void
    {
        app()->getContainer()->set(PlatformUpdaterService::class, new ThrowingUpdater());

        $this->work();

        self::assertSame(
            ['state' => ModuleInstallRunner::FAILED, 'error' => 'Disk is full'],
            ModuleInstallRunner::state(self::SLUG),
        );
    }

    public function test_an_unknown_platform_code_gets_the_general_line(): void
    {
        self::assertSame(
            __('admin-marketplace.errors.ratelimit_exceeded'),
            ( new PlatformException('slow down', 'ratelimit.exceeded') )->reason(),
        );
        self::assertSame(
            __('admin-marketplace.errors.unknown'),
            ( new PlatformException('new thing', 'release.something_new') )->reason(),
        );
        self::assertSame(
            __('admin-marketplace.errors.platform_status', ['status' => 502]),
            ( new PlatformException('Bad gateway', '', null, [], 502) )->reason(),
        );
    }

    private function work(): void
    {
        ModuleInstallRunner::queue(self::SLUG);
        self::assertTrue(app(QueueService::class)->workOnce(), 'the job ran and did not throw');
        self::assertCount(
            0,
            $this->ownRows('queue_jobs', 'id')->where('type', InstallMarketplaceModuleJob::class),
            'a failed install is not handed back to the queue for a retry',
        );
    }
}
