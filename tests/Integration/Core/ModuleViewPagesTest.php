<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Support\ModuleServiceProvider;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ModuleViewPagesTest extends IntegrationTestCase
{
    private string $pages;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootApp();

        $this->pages = sys_get_temp_dir() . '/flute-pages-' . bin2hex(random_bytes(4));
        mkdir($this->pages . '/guide', 0o775, true);
        foreach (['index', 'about', 'guide/index', 'guide/start'] as $page) {
            file_put_contents($this->pages . '/' . $page . '.blade.php', $page);
        }
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->pages));

        parent::tearDown();
    }

    public function test_pages_in_subfolders_keep_their_folder_in_the_address(): void
    {
        $provider = new class extends ModuleServiceProvider {
            public function boot(\DI\Container $container): void
            {
            }

            public function register(\DI\Container $container): void
            {
            }

            public function registerPages(string $directory): void
            {
                $this->recursivelyRegisterViewPages($directory, 'example');
            }
        };
        $provider->setModuleName('Example' . bin2hex(random_bytes(3)));
        $provider->registerPages($this->pages);

        $paths = [];
        foreach (router()->getRoutes()->all() as $route) {
            $paths[] = $route->getPath();
        }

        foreach (['/example', '/example/about', '/example/guide', '/example/guide/start'] as $expected) {
            self::assertContains($expected, $paths);
        }
        self::assertNotContains('/example/start', $paths);
    }
}
