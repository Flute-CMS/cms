<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use DateTimeImmutable;
use Flute\Core\App;
use Flute\Core\Cache\CacheKeys;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Module;
use Flute\Core\Database\Entities\NavbarItem;
use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Modules\Sections\Sections\ModuleBlocks;
use Flute\Core\Modules\Sections\Services\SlugMap;
use Flute\Core\ModulesManager\ModuleDependencies;
use Flute\Core\ModulesManager\ModuleLicence;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\ModulesManager\ModuleMenu;
use Flute\Core\Platform\Storage\PlatformInstallationStore;
use Flute\Core\Platform\Update\InstallationGrantCache;
use Flute\Core\Queue\DatabaseQueue;
use Flute\Core\Queue\QueueService;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Runtime\WorkerRuntime;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Template\Template;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use RuntimeException;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Response;

#[Group('solo')]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ModuleLicenceBootTest extends IntegrationTestCase
{
    private const KEY = 'Gamma';

    private const BLOCK = 'gamma.panel';

    private App $app;

    private string $token;

    private array $siteRows = [];

    private ?SectionPage $page = null;

    private ?NavbarItem $item = null;

    protected static function ownedTables(): array
    {
        return ['queue_jobs'];
    }

    protected function setUp(): void
    {
        defined('FLUTE_IONCUBE_AVAILABLE') || define('FLUTE_IONCUBE_AVAILABLE', true);
        parent::setUp();
        $this->app = $this->bootApp();
        $this->app->get(DatabaseConnection::class)->getOrm();

        // The test database is a copy of the dev site, which may hold its own link row.
        $this->siteRows = db()->select()->from('platform_installation')->fetchAll();
        $store = new PlatformInstallationStore();
        $store->clear();
        $this->token = 'lic-fixture-' . bin2hex(random_bytes(8));
        $store->saveBinding('', ['installation_token' => $this->token, 'installation' => ['id' => 'inst-lic-test']]);
        app()->getContainer()->set(PlatformInstallationStore::class, $store);
        config()->set('app.url', 'https://lic.example.test');

        self::fixture(path('app/Modules/' . self::KEY));
        $row = Module::findOne(['key' => self::KEY]) ?? new Module();
        $row->key = self::KEY;
        $row->name = self::KEY;
        $row->description = '';
        $row->status = ModuleManager::ACTIVE;
        $row->saveOrFail();

        $this->item = new NavbarItem();
        $this->item->title = 'Gamma menu';
        $this->item->url = '/gamma/page';
        $this->item->icon = '';
        ModuleMenu::own(self::KEY, $this->item);

        $this->forgetModuleCaches();
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg(path('app/Modules/' . self::KEY)));
        Module::findOne(['key' => self::KEY])?->delete();
        db()->delete('module_nav_items')->where('module', self::KEY)->run();
        $this->item?->delete();
        $this->page?->delete();
        $this->app->get(SlugMap::class)->invalidate();
        @unlink(self::grantPath($this->token));
        @unlink(self::grantPath($this->token) . '.refresh');
        ( new PlatformInstallationStore() )->clear();
        foreach ($this->siteRows as $row) {
            db()->insert('platform_installation')->values($row)->run();
        }
        $this->forgetModuleCaches();

        parent::tearDown();
    }

    public function test_a_module_without_a_licence_stays_off_and_leaves_its_data_alone(): void
    {
        $slug = $this->publishPageWithTheBlock();

        $manager = $this->freshManager();
        $manager->initialize();

        self::assertArrayNotHasKey(self::KEY, $GLOBALS['gamma_booted'] ?? []);
        self::assertTrue($manager->getWithheld()->has(self::KEY));
        self::assertFalse($manager->getActive()->has(self::KEY));
        self::assertFalse(class_exists('Flute\\Modules\\Gamma\\Services\\Probe'));

        self::assertSame(200, $this->dispatch('/')->getStatusCode());
        self::assertSame(404, $this->dispatch('/gamma/page')->getStatusCode());
        $page = $this->dispatch('/' . $slug);
        self::assertSame(200, $page->getStatusCode());
        self::assertStringContainsString('LIC-FAQ-MARK', (string) $page->getContent());
        self::assertStringNotContainsString('GAMMA-BLOCK', (string) $page->getContent());
        self::assertFalse(ModuleBlocks::has(self::BLOCK));
        self::assertSame([], $this->shownMenu());

        app(Template::class)->addNamespace('admin-ui', path('app/Core/Modules/Admin/UI/Resources/views'));
        $banner = view('admin-ui::shell.partials.module-licence', ['shellCan' => static fn(): bool => true])->render();
        self::assertStringContainsString('data-module-licence-bar', $banner);
        self::assertStringContainsString(self::KEY, $banner);
        self::assertStringContainsString(e(app(ModuleLicence::class)->renewUrl()), $banner);

        self::assertSame(ModuleManager::ACTIVE, Module::findOne(['key' => self::KEY])?->status);
        $stored = SectionPage::findOne(['slug' => $slug]);
        self::assertContains(self::BLOCK, array_column($stored?->published['sections'] ?? [], 'type'));
    }

    public function test_the_module_works_again_once_the_grant_lists_it(): void
    {
        $slug = $this->publishPageWithTheBlock();
        $this->grant(['gamma' => true]);

        $manager = $this->freshManager();
        $manager->initialize();

        self::assertArrayHasKey(self::KEY, $GLOBALS['gamma_booted'] ?? []);
        self::assertTrue($manager->getActive()->has(self::KEY));
        self::assertTrue($manager->getWithheld()->isEmpty());

        $route = $this->dispatch('/gamma/page');
        self::assertSame(200, $route->getStatusCode());
        self::assertSame('GAMMA-PAGE', $route->getContent());
        self::assertStringContainsString('GAMMA-BLOCK', (string) $this->dispatch('/' . $slug)->getContent());
        self::assertSame([$this->item?->id], array_column($this->shownMenu(), 'id'));
    }

    public function test_a_grant_for_another_domain_or_past_its_grace_keeps_the_module_off(): void
    {
        $this->grant(['gamma' => true], domain: 'other.example.test');
        $manager = $this->freshManager();
        $manager->initialize();
        self::assertTrue($manager->getWithheld()->has(self::KEY));

        @unlink(self::grantPath($this->token));
        $this->grant(['gamma' => true], issuedAt: time() - 172800);
        $this->forgetModuleCaches();
        $again = $this->freshManager();
        $again->initialize();
        self::assertTrue($again->getWithheld()->has(self::KEY));
        self::assertArrayNotHasKey(self::KEY, $GLOBALS['gamma_booted'] ?? []);
    }

    public function test_a_refusal_the_check_missed_leaves_the_site_up_in_debug_too(): void
    {
        $this->grant(['gamma' => true]);
        touch(path('app/Modules/' . self::KEY . '/refuse'));
        config()->set('app.debug', true);

        $manager = $this->freshManager();
        $manager->initialize();

        self::assertArrayNotHasKey(self::KEY, $GLOBALS['gamma_booted'] ?? []);
        self::assertSame(200, $this->dispatch('/')->getStatusCode());
        self::assertSame(404, $this->dispatch('/gamma/page')->getStatusCode());

        router()->get('/gamma/late', static function (): never {
            throw new RuntimeException('FLUTE_LICENSE_ERROR module_not_licensed: gamma');
        });
        router()->get('/gamma/broken', static function (): never {
            throw new RuntimeException('An ordinary failure');
        });
        foreach ([true, false] as $debug) {
            config()->set('app.debug', $debug);
            self::assertSame(404, $this->dispatch('/gamma/late')->getStatusCode(), $debug ? 'debug' : 'production');
        }
        self::assertSame(500, $this->dispatch('/gamma/broken')->getStatusCode());
    }

    public function test_a_changed_decision_restarts_the_workers_and_drops_the_stored_pages(): void
    {
        $generation = WorkerRuntime::generationFile(\BASE_PATH);
        $this->grant(['gamma' => true]);
        $this->freshManager()->initialize();
        self::assertSame('', cache()->get('modules.licence.withheld.' . PHP_VERSION_ID));
        $before = (string) @file_get_contents($generation);
        cache()->set('licence-page-probe', 'stored', 3600, [CacheKeys::PAGE_CACHE_TAG]);

        @unlink(self::grantPath($this->token));
        $this->forgetModuleCaches();
        $this->freshManager()->initialize();

        self::assertSame(self::KEY, cache()->get('modules.licence.withheld.' . PHP_VERSION_ID));
        self::assertNotSame($before, (string) @file_get_contents($generation));
        self::assertNull(cache()->get('licence-page-probe'));
    }

    public function test_a_job_of_a_module_without_a_licence_waits_instead_of_spending_its_attempts(): void
    {
        $this->setAside('queue_jobs', [], 'available_at', '2999-01-01 00:00:00');
        $this->freshManager()->initialize();
        $withheld = app(DatabaseQueue::class)->push('Flute\\Modules\\Gamma\\Jobs\\PingJob', []);
        self::assertTrue(app(QueueService::class)->workOnce());
        $this->assertWaiting($withheld);
    }

    public function test_a_job_whose_module_refuses_to_load_waits_too(): void
    {
        $this->setAside('queue_jobs', [], 'available_at', '2999-01-01 00:00:00');
        $this->grant(['gamma' => true]);
        touch(path('app/Modules/' . self::KEY . '/refuse'));
        $this->freshManager()->initialize();

        $refused = app(DatabaseQueue::class)->push('Flute\\Modules\\Gamma\\Jobs\\PingJob', []);
        self::assertTrue(app(QueueService::class)->workOnce());
        $this->assertWaiting($refused);
    }

    /**
     * Writes a module that behaves as an encoded one: every code file refuses to load unless the cached grant
     * lists it, as the guard compiled into a marketplace module does. `refuse` in its folder makes it refuse anyway.
     */
    public static function fixture(string $root): void
    {
        foreach (['Providers', 'Services', 'Jobs', 'Studio', 'Resources/views'] as $folder) {
            @mkdir($root . '/' . $folder, 0o775, true);
        }
        file_put_contents($root . '/lic.txt', 'fixture');
        file_put_contents($root . '/module.json', json_encode([
            'name' => self::KEY,
            'version' => '1.0.0',
            'providers' => ['Flute\\Modules\\Gamma\\Providers\\GammaProvider'],
            'dependencies' => ['flute' => '^2.0'],
        ]));
        file_put_contents($root . '/guard.php', <<<'PHP'
            <?php

            $gammaToken = (new \Flute\Core\Platform\Storage\PlatformInstallationStore())->installationToken();
            $gammaGrant = $gammaToken === null ? null : \Flute\Core\Platform\Update\InstallationGrantCache::read(
                storage_path(\Flute\Core\Platform\Update\InstallationGrantCache::DIRECTORY),
                $gammaToken,
            );
            if (($gammaGrant['modules']['gamma'] ?? null) !== true || is_file(__DIR__ . '/refuse')) {
                throw new \RuntimeException('FLUTE_LICENSE_ERROR module_not_licensed: gamma');
            }
            PHP);
        file_put_contents($root . '/Providers/GammaProvider.php', <<<'PHP'
            <?php

            namespace Flute\Modules\Gamma\Providers;

            require __DIR__ . '/../guard.php';

            use Flute\Core\Modules\Sections\Sections\ModuleBlocks;
            use Flute\Modules\Gamma\Studio\PanelSection;

            final class GammaProvider extends \Flute\Core\Support\ModuleServiceProvider
            {
                public function register(\DI\Container $container): void
                {
                    $GLOBALS['gamma_booted']['Gamma'] = true;
                }

                public function boot(\DI\Container $container): void
                {
                    $this->loadViews('Resources/views', 'gamma');
                    router()->get('/gamma/page', static fn() => new \Symfony\Component\HttpFoundation\Response('GAMMA-PAGE'));
                    ModuleBlocks::has(PanelSection::KEY) || ModuleBlocks::register(PanelSection::KEY, PanelSection::class);
                }
            }
            PHP);
        file_put_contents($root . '/Services/Probe.php', <<<'PHP'
            <?php

            namespace Flute\Modules\Gamma\Services;

            require __DIR__ . '/../guard.php';

            final class Probe
            {
            }
            PHP);
        file_put_contents($root . '/Jobs/PingJob.php', <<<'PHP'
            <?php

            namespace Flute\Modules\Gamma\Jobs;

            require __DIR__ . '/../guard.php';

            final class PingJob implements \Flute\Core\Queue\Contracts\JobInterface
            {
                public function handle(array $payload): void
                {
                }
            }
            PHP);
        file_put_contents($root . '/Studio/PanelSection.php', <<<'PHP'
            <?php

            namespace Flute\Modules\Gamma\Studio;

            require __DIR__ . '/../guard.php';

            use Flute\Core\Modules\Sections\Sections\DataPolicy;
            use Flute\Core\Modules\Sections\Sections\Section;
            use Flute\Core\Modules\Sections\Sections\SectionMeta;

            final class PanelSection extends Section
            {
                public const KEY = 'gamma.panel';

                public static function key(): string
                {
                    return self::KEY;
                }

                public static function meta(): SectionMeta
                {
                    return new SectionMeta(label: 'Gamma', icon: 'sl.linear.widget', category: 'game', dataPolicy: DataPolicy::none());
                }

                public static function fields(): array
                {
                    return [];
                }

                public static function view(): string
                {
                    return 'gamma::panel';
                }
            }
            PHP);
        file_put_contents($root . '/Resources/views/panel.blade.php', '<div class="gamma-panel">GAMMA-BLOCK</div>');
    }

    private function assertWaiting(int $id): void
    {
        $row =
            $this->ownRows('queue_jobs', 'attempts', 'available_at', 'reserved_at')->where('id', $id)->fetchAll()[0]
            ?? null;
        self::assertIsArray($row, 'the job is still queued');
        self::assertSame(0, (int) $row['attempts']);
        self::assertNull($row['reserved_at']);
        self::assertGreaterThan(time() + 300, strtotime((string) $row['available_at']));
    }

    private function publishPageWithTheBlock(): string
    {
        $slug = 'gamma-' . bin2hex(random_bytes(4));
        $document = [
            'version' => 1,
            'meta' => ['title' => 'Licence', 'slug' => $slug, 'seo' => ['description' => '']],
            'sections' => [
                ['id' => 's_licfaq', 'type' => 'faq', 'settings' => ['title' => 'LIC-FAQ-MARK', 'items' => []]],
                ['id' => 's_licblk', 'type' => self::BLOCK, 'settings' => []],
            ],
        ];
        $this->page = new SectionPage();
        $this->page->name = 'Licence';
        $this->page->slug = $slug;
        $this->page->draft = $document;
        $this->page->published = $document;
        $this->page->revision = 1;
        $this->page->publishedAt = new DateTimeImmutable();
        $this->page->createdAt = new DateTimeImmutable();
        $this->page->saveOrFail();
        $this->app->get(SlugMap::class)->invalidate();

        return $slug;
    }

    /** @param array<string, bool> $modules */
    private function grant(array $modules, string $domain = 'lic.example.test', ?int $issuedAt = null): void
    {
        $issued = $issuedAt ?? ( time() - 60 );
        $payload = base64_encode(json_encode([
            'installation' => 'inst-lic-test',
            'domain' => $domain,
            'modules' => $modules,
            'issued_at' => $issued,
            'refresh_at' => $issued + 21600,
            'grace_until' => $issued + 172800,
        ]));
        $directory = storage_path(InstallationGrantCache::DIRECTORY);
        @mkdir($directory, 0o775, true);
        self::assertTrue(InstallationGrantCache::store(
            $directory,
            $this->token,
            [
                'payload' => $payload,
                'signature' => str_repeat('A', 86) . '==',
            ],
            $domain,
        ));
    }

    private static function grantPath(string $token): string
    {
        return storage_path(InstallationGrantCache::DIRECTORY) . '/' . hash('sha256', $token);
    }

    /** @return list<array<string, mixed>> */
    private function shownMenu(): array
    {
        return ModuleMenu::shape([['id' => $this->item?->id, 'children' => []]]);
    }

    private function dispatch(string $uri): Response
    {
        $request = FluteRequest::create($uri, 'GET');
        $this->app->bind(FluteRequest::class, $request);

        return $this->app->get(RouterInterface::class)->dispatch($request);
    }

    private function freshManager(): ModuleManager
    {
        $manager = new ModuleManager(app(ModuleDependencies::class), app(EventDispatcher::class));
        app()->getContainer()->set(ModuleManager::class, $manager);

        return $manager;
    }

    private function forgetModuleCaches(): void
    {
        foreach ([
            'flute.modules.json',
            'flute.modules.collection',
            CacheKeys::modulesAllDb(),
            'modules.dependencies.hash',
        ] as $key) {
            cache()->delete($key);
        }
    }
}
