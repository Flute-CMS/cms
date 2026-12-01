<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Core\Template\Blade;
use Flute\Tests\Support\FluteTestCase;
use Illuminate\Container\Container as IlluminateContainer;
use Illuminate\Support\Facades\Facade;

final class AdminScriptPartialsTest extends FluteTestCase
{
    private const ASSETS = 'app/Core/Modules/Admin/UI/Resources/assets/';

    private const SHELL = 'app/Core/Modules/Admin/Resources/views/ui/shell-chrome.blade.php';

    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmp = sys_get_temp_dir() . '/flute-admin-scripts-' . bin2hex(random_bytes(6));
        @mkdir($this->tmp . '/main', 0o777, true);
    }

    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        IlluminateContainer::setInstance(null);
        exec('rm -rf ' . escapeshellarg($this->tmp));
        parent::tearDown();
    }

    public function test_the_tables_runtime_is_every_chunk_on_disk_with_core_first_and_boot_last(): void
    {
        $scripts = $this->scripts('tables-scripts');

        self::assertSame('admin-tables-core', $scripts[0]);
        self::assertSame('admin-tables-boot', $scripts[count($scripts) - 1]);
        self::assertSame($this->onDisk('admin-tables-*.js'), $this->sorted($scripts));
    }

    public function test_the_palette_and_i18n_chunks_load_before_their_entry_points(): void
    {
        self::assertSame(['admin-palette-links', 'admin-palette'], $this->scripts('palette-scripts'));
        self::assertSame($this->onDisk('admin-palette*.js'), $this->sorted($this->scripts('palette-scripts')));
        self::assertSame(['admin-i18n-menu', 'admin-i18n'], $this->scripts('i18n-scripts'));
        self::assertSame($this->onDisk('admin-i18n*.js'), $this->sorted($this->scripts('i18n-scripts')));
    }

    public function test_before_and_after_join_the_same_bundle_around_the_family(): void
    {
        self::assertSame(
            ['a', 'admin-i18n-menu', 'admin-i18n', 'b'],
            $this->scripts(
                'i18n-scripts',
                "['before' => ['Core/Modules/Admin/UI/Resources/assets/a.js'], 'after' => ['Core/Modules/Admin/UI/Resources/assets/b.js']]",
            ),
        );
    }

    public function test_the_admin_shell_loads_each_family_only_through_its_partial(): void
    {
        $shell = (string) file_get_contents(self::projectPath(self::SHELL));

        foreach (['tables-scripts', 'palette-scripts', 'i18n-scripts'] as $partial) {
            self::assertSame(1, substr_count($shell, "@include('admin::ui.partials.{$partial}'"), $partial);
        }
        foreach (['admin-tables-', 'admin-palette', 'admin-i18n'] as $family) {
            self::assertStringNotContainsString('assets/' . $family, $shell, $family . ' is loaded by hand');
        }
    }

    /** @return list<string> script names in the order the partial bundles them */
    private function scripts(string $partial, string $data = '[]'): array
    {
        $blade = new Blade([$this->tmp . '/main'], $this->tmp . '/cache');
        $blade->addNamespace('admin', self::projectPath('app/Core/Modules/Admin/Resources/views'));
        $blade->directive(
            'bundle',
            static fn(string $expression): string => "<?php foreach ([{$expression}][0] as \$f) { echo '[' . \$f . ']'; } ?>",
        );
        file_put_contents($this->tmp . '/main/probe.blade.php', "@include('admin::ui.partials.{$partial}', {$data})");

        preg_match_all(
            '#\[Core/Modules/Admin/UI/Resources/assets/([a-z0-9-]+)\.js\]#',
            $blade->render('probe'),
            $found,
        );

        return $found[1];
    }

    /** @return list<string> */
    private function onDisk(string $glob): array
    {
        return $this->sorted(array_map(
            static fn(string $file): string => basename($file, '.js'),
            glob(self::projectPath(self::ASSETS . $glob)) ?: [],
        ));
    }

    /**
     * @param list<string> $names
     * @return list<string>
     */
    private function sorted(array $names): array
    {
        sort($names);

        return $names;
    }
}
