<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use Flute\Admin\Packages\Marketplace\Services\MarketplaceService;
use Flute\Admin\Packages\Marketplace\Services\PlatformCatalogSource;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Platform\Client\PlatformClient;
use Flute\Core\Platform\Storage\PlatformInstallationStore;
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
final class MarketplacePageOutageTest extends IntegrationTestCase
{
    /** @var array<array-key, mixed> */
    private array $siteRows = [];

    private MockHandler $platform;

    private MarketplaceService $service;

    private string $slug = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootApp('/admin')->get(DatabaseConnection::class)->getOrm();

        $this->siteRows = db()->select()->from('platform_installation')->fetchAll();
        $store = new PlatformInstallationStore();
        $store->clear();
        $store->saveBinding('', ['installation_token' => 'install-token', 'installation' => ['id' => 'inst-page']]);
        $this->platform = new MockHandler();
        $client = new PlatformClient(
            new Client(['handler' => $this->platform, 'http_errors' => false]),
            static fn(int $ms) => null,
            'https://platform.test',
        );
        $this->service = new MarketplaceService(new PlatformCatalogSource($client, $store));
        $this->slug = 'zzpage' . bin2hex(random_bytes(3));
        cache()->delete('marketplace_api_down');
    }

    protected function tearDown(): void
    {
        cache()->delete('marketplace_module_page_' . $this->slug);
        cache()->delete('marketplace_api_down');
        ( new PlatformInstallationStore() )->clear();
        foreach ($this->siteRows as $row) {
            db()->insert('platform_installation')->values($row)->run();
        }
        parent::tearDown();
    }

    public function test_an_unreachable_platform_is_asked_once_and_does_not_mark_the_marketplace_down(): void
    {
        $timeout = new ConnectException('timed out', new Request('GET', 'https://platform.test'));
        $this->platform->append($timeout, $timeout);

        self::assertSame([], $this->service->getModulePage($this->slug));
        self::assertSame([], $this->service->getModulePage($this->slug));
        self::assertCount(1, $this->platform);
        self::assertNotTrue(cache()->get('marketplace_api_down'));
    }

    public function test_a_module_without_a_page_gives_an_empty_page(): void
    {
        $this->platform->append(new Response(404, [], '{"code":"catalog.not_found","message":"product not found"}'));

        self::assertSame([], $this->service->getModulePage($this->slug));
    }

    public function test_a_garbage_answer_gives_an_empty_page(): void
    {
        $this->platform->append(new Response(200, ['Content-Type' => 'text/html'], '<html>oops</html>'));

        self::assertSame([], $this->service->getModulePage($this->slug));
    }

    public function test_a_page_is_read_once_and_served_from_cache(): void
    {
        $this->platform->append(new Response(200, [], (string) json_encode(['product' => ['slug' => $this->slug]])));

        self::assertSame(['product' => ['slug' => $this->slug]], $this->service->getModulePage($this->slug));
        self::assertSame(['product' => ['slug' => $this->slug]], $this->service->getModulePage($this->slug));
        self::assertCount(0, $this->platform);
    }

    public function test_the_page_waits_out_a_marketplace_already_known_to_be_down(): void
    {
        cache()->set('marketplace_api_down', true, 30);
        $this->platform->append(new Response(200, [], '{}'));

        self::assertSame([], $this->service->getModulePage($this->slug));
        self::assertCount(1, $this->platform);
    }
}
