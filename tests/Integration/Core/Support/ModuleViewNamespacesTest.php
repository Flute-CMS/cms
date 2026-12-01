<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Support;

use Flute\Core\Support\ModuleServiceProvider;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ModuleViewNamespacesTest extends IntegrationTestCase
{
    private string $root = '';

    protected function tearDown(): void
    {
        if ($this->root !== '') {
            array_map('unlink', glob($this->root . '/Resources/*/*') ?: []);
            array_map('rmdir', glob($this->root . '/Resources/*') ?: []);
            rmdir($this->root . '/Resources');
            rmdir($this->root);
        }

        parent::tearDown();
    }

    public function test_a_module_with_pages_keeps_its_views_namespace(): void
    {
        $this->bootApp();
        $this->root = sys_get_temp_dir() . '/zz-module-' . bin2hex(random_bytes(4));
        foreach (['pages' => 'page', 'views' => 'card'] as $dir => $view) {
            mkdir($this->root . '/Resources/' . $dir, 0o777, true);
            file_put_contents("{$this->root}/Resources/{$dir}/{$view}.blade.php", $view);
        }

        $module = 'Zz' . bin2hex(random_bytes(4));
        $provider = new class($this->root, $module) extends ModuleServiceProvider {
            public function __construct(
                private string $root,
                private string $module,
            ) {
            }

            public function getModuleName(): string
            {
                return $this->module;
            }

            protected function getModulePath(string $path = ''): string
            {
                return $this->root . ( $path ? '/' . $path : '' );
            }
        };

        $provider->loadViews('Resources/pages', 'zz-views');
        $provider->loadViews('Resources/views', 'zz-views');

        self::assertTrue(view()->exists('zz-views::page'));
        self::assertTrue(view()->exists('zz-views::card'));
    }
}
