<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use Flute\Admin\Packages\Marketplace\Pages\MarketplaceListPage;
use Flute\Admin\Packages\Marketplace\Services\MarketplaceService;
use Flute\Admin\Packages\Marketplace\Services\PlatformCatalogSource;
use Flute\Admin\Packages\Marketplace\Support\MarketplaceCatalog;
use Flute\Admin\Packages\Update\Queries\UpdateListQuery;
use Flute\Admin\Packages\Update\Support\UpdateRunner;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Platform\Client\PlatformClient;
use Flute\Core\Platform\Storage\PlatformInstallationStore;
use Flute\Core\Platform\Update\PlatformUpdaterService;
use Flute\Core\Update\Services\UpdateService;
use Flute\Tests\Support\IntegrationTestCase;
use GuzzleHttp\Client;
use GuzzleHttp\Promise\PromiseInterface;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Message\RequestInterface;
use RuntimeException;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class DisconnectedSiteTest extends IntegrationTestCase
{
    /** @var array<array-key, mixed> */
    private array $siteRows = [];

    /** @var list<string> */
    private array $requests = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootApp('/admin')->get(DatabaseConnection::class)->getOrm();

        $this->siteRows = db()->select()->from('platform_installation')->fetchAll();
        $store = new PlatformInstallationStore();
        $store->clear();
        $client = new PlatformClient(
            new Client(['handler' => function (RequestInterface $request): PromiseInterface {
                $this->requests[] = (string) $request->getUri();

                throw new RuntimeException('a disconnected site must not call out');
            }]),
            static fn(int $ms) => null,
            'https://platform.test',
        );
        $container = app()->getContainer();
        $container->set(PlatformInstallationStore::class, $store);
        $container->set(PlatformClient::class, $client);
        $container->set(PlatformCatalogSource::class, new PlatformCatalogSource($client, $store));
        cache()->delete(UpdateListQuery::PLATFORM_CHECK);
        cache()->delete('marketplace_api_down');
        // Left by the time the site was connected: it must not be shown either.
        cache()->set('marketplace_modules_platform_' . app()->getLang(), [['slug' => 'zzstale']], 60);
        cache()->set('marketplace_themes_platform_' . app()->getLang(), [['slug' => 'zzstale']], 60);
    }

    protected function tearDown(): void
    {
        cache()->delete('marketplace_modules_platform_' . app()->getLang());
        cache()->delete('marketplace_themes_platform_' . app()->getLang());
        foreach ($this->siteRows as $row) {
            db()->insert('platform_installation')->values($row)->run();
        }
        parent::tearDown();
    }

    #[TestWith([''])]
    #[TestWith(['FL-00000000000000000000000000000000'])]
    public function test_nothing_is_listed_and_nothing_is_asked(string $savedKey): void
    {
        config()->set('app.flute_key', $savedKey);
        $service = new MarketplaceService();

        self::assertSame([], $service->getModules());
        self::assertSame([], $service->getModules(true));
        self::assertSame([], $service->getThemes());
        self::assertSame([], $service->getThemes(true));
        self::assertSame([], $service->getModuleBySlug('zzstale'));
        self::assertSame([], $service->getModuleVersions('zzstale'));
        self::assertSame([], $service->getModulePage('zzstale'));
        self::assertSame([], ( new MarketplaceCatalog() )->all());

        $updates = ( new UpdateListQuery(app(UpdateService::class)) )->all();
        self::assertSame([], array_filter($updates, static fn(array $row): bool => $row['type'] !== 'cms'));
        self::assertSame([], $this->requests);
    }

    #[TestWith([''])]
    #[TestWith(['FL-00000000000000000000000000000000'])]
    public function test_a_download_is_refused_with_the_connect_message(string $savedKey): void
    {
        config()->set('app.flute_key', $savedKey);
        $refusal = __('admin-marketplace.messages.platform_disconnected');

        foreach (['module', 'theme'] as $type) {
            self::assertSame(
                ['ok' => false, 'message' => $refusal],
                app(PlatformUpdaterService::class)->install('zzstale', $type),
            );
            self::assertSame($refusal, ( new UpdateRunner() )->applyOne($type, 'zzstale', '1.0.0')['message']);
        }
        self::assertSame([], $this->requests);
    }

    public function test_the_catalogue_screen_offers_to_connect(): void
    {
        $page = new MarketplaceListPage();
        $schema = (string) json_encode($page->schema(PageContext::permissive([], []))->toArray());

        self::assertStringContainsString('marketplace-no-key', $schema);
        self::assertStringNotContainsString('zzstale', $schema);
        self::assertSame([], $this->requests);
    }
}
