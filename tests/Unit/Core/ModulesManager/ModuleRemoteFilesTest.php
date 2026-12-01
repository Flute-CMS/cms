<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\ModulesManager;

require_once dirname(__DIR__, 3) . '/Support/logs_stub.php';
require_once dirname(__DIR__, 3) . '/Support/url_stub.php';

use Flute\Core\Cache\Adapters\ArrayAdapterCacheDriver;
use Flute\Core\ModulesManager\ModuleRemoteFiles;
use Flute\Tests\Support\FluteTestCase;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Psr\Log\NullLogger;
use Symfony\Component\Filesystem\Filesystem;

final class ModuleRemoteFilesTest extends FluteTestCase
{
    private const VIDEO = 'Resources/assets/intro/a.mp4';

    private const BYTES = 'intro video bytes';

    private string $tmp;

    /** @var list<array{request: Request}> */
    private array $requests = [];

    private ArrayAdapterCacheDriver $cache;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tmp = sys_get_temp_dir() . '/flute-remote-' . bin2hex(random_bytes(6));
        $this->cache = new ArrayAdapterCacheDriver([], new NullLogger());
        $this->module([
            'module.json' => json_encode([
                'name' => 'Shop',
                'package' => ['remote' => ['Resources/assets/intro/*.mp4']],
            ]),
            ModuleRemoteFiles::LIST => json_encode([
                'slug' => 'shop',
                'version' => '3.0.0',
                'files' => [self::VIDEO => ['sha256' => hash('sha256', self::BYTES), 'size' => strlen(self::BYTES)]],
            ]),
        ]);
    }

    protected function tearDown(): void
    {
        ( new Filesystem() )->remove($this->tmp);

        parent::tearDown();
    }

    public function test_a_checkout_reads_its_own_file_and_never_asks_the_platform(): void
    {
        $this->module([self::VIDEO => 'local']);

        self::assertSame($this->tmp . '/modules/Shop/' . self::VIDEO, $this->files([])->path('Shop', self::VIDEO));
        self::assertSame([], $this->requests);
    }

    public function test_a_package_fetches_the_file_once_and_reads_the_copy_after(): void
    {
        $files = $this->files([new Response(200, [], self::BYTES)]);

        $path = $files->path('Shop', self::VIDEO);

        self::assertSame(self::BYTES, (string) file_get_contents((string) $path));
        self::assertSame($path, $files->path('Shop', self::VIDEO));
        self::assertCount(1, $this->requests);
        self::assertSame(
            'https://platform.test/v2/packages/shop/3.0.0/files/' . hash('sha256', self::BYTES),
            (string) $this->requests[0]['request']->getUri(),
        );
        self::assertSame([], $files->missing());
    }

    public function test_other_contents_than_the_package_lists_are_thrown_away(): void
    {
        $files = $this->files([new Response(200, [], 'tampered bytes!!!')]);

        self::assertNull($files->path('Shop', self::VIDEO));
        self::assertSame([], glob($this->tmp . '/storage/Shop/*') ?: []);
        self::assertNull($files->url('Shop', self::VIDEO));
    }

    public function test_a_platform_without_the_file_leaves_it_missing_and_out_of_the_page(): void
    {
        $files = $this->files([new Response(404)]);

        self::assertNotNull($files->url('Shop', self::VIDEO));
        self::assertNull($files->path('Shop', self::VIDEO));
        self::assertNull($files->url('Shop', self::VIDEO));
        self::assertSame(
            [['module' => 'Shop', 'path' => self::VIDEO, 'size' => strlen(self::BYTES)]],
            $files->missing(),
        );
    }

    public function test_the_market_folder_is_never_missing(): void
    {
        $this->module([
            ModuleRemoteFiles::LIST => json_encode([
                'slug' => 'shop',
                'version' => '3.0.0',
                'files' => ['market/store.webp' => ['sha256' => hash('sha256', 'shot'), 'size' => 4]],
            ]),
        ]);

        self::assertSame([], $this->files([])->missing());
        self::assertFalse($this->files([])->isServed('Shop', 'market/store.webp'));
    }

    public function test_an_unreachable_platform_is_a_miss_not_an_error(): void
    {
        $files = $this->files([new ConnectException('refused', new Request('GET', 'https://platform.test'))]);

        self::assertNull($files->path('Shop', self::VIDEO));
        self::assertCount(1, $files->missing());
    }

    public function test_the_page_address_carries_the_hash_and_is_same_origin(): void
    {
        $url = $this->files([])->url('Shop', self::VIDEO);

        self::assertSame(
            'https://site.test/module-files/Shop/' . self::VIDEO . '?v=' . substr(hash('sha256', self::BYTES), 0, 12),
            $url,
        );
    }

    public function test_only_paths_the_module_declares_are_served(): void
    {
        $files = $this->files([]);

        self::assertTrue($files->isServed('Shop', self::VIDEO));
        self::assertFalse($files->isServed('Shop', 'module.json'));
        self::assertFalse($files->isServed('Shop', 'Resources/assets/intro/../../../module.json'));
        self::assertFalse($files->isServed('Shop', 'Resources/assets/intro/deep/a.mp4'));
        self::assertNull($files->path('Shop', 'Providers/ShopProvider.php'));
    }

    /** @param list<Response|ConnectException> $answers */
    private function files(array $answers): ModuleRemoteFiles
    {
        $stack = HandlerStack::create(new MockHandler($answers));
        $stack->push(Middleware::history($this->requests));

        return new ModuleRemoteFiles(
            new Client(['handler' => $stack]),
            'https://platform.test',
            $this->tmp . '/modules',
            $this->tmp . '/storage',
            $this->cache,
        );
    }

    /** @param array<string, string> $files */
    private function module(array $files): void
    {
        foreach ($files as $path => $contents) {
            ( new Filesystem() )->dumpFile($this->tmp . '/modules/Shop/' . $path, $contents);
        }
    }
}
