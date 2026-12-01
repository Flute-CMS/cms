<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\UI;

use Flute\Core\Template\Blade;
use Flute\Core\UI\Providers\UIKitServiceProvider;
use Flute\Tests\Support\FluteTestCase;
use Illuminate\Container\Container as IlluminateContainer;
use Illuminate\Support\Facades\Facade;

final class ControlsScriptsPartialTest extends FluteTestCase
{
    private const KIT = 'app/Core/UI/Resources/assets/kit/';

    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmp = sys_get_temp_dir() . '/flute-controls-scripts-' . bin2hex(random_bytes(6));
        @mkdir($this->tmp . '/main', 0o777, true);
    }

    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        IlluminateContainer::setInstance(null);
        exec('rm -rf ' . escapeshellarg($this->tmp));
        parent::tearDown();
    }

    public function test_the_whole_kit_is_every_chunk_on_disk_between_the_core_and_the_entry(): void
    {
        $scripts = $this->scripts("@include('ui::partials.controls-scripts')");

        self::assertSame('controls-core', $scripts[0]);
        self::assertSame('controls', $scripts[count($scripts) - 1]);

        $onDisk = array_map(
            static fn(string $file): string => basename($file, '.js'),
            glob(self::projectPath(self::KIT . 'controls*.js')) ?: [],
        );
        sort($onDisk);
        $listed = $scripts;
        sort($listed);
        self::assertSame(
            $onDisk,
            $listed,
            'a chunk on disk is missing from the list, or the list names a file that is gone',
        );
    }

    public function test_a_shell_with_its_own_controls_gets_the_core_the_named_families_and_the_entry(): void
    {
        self::assertSame(
            ['controls-core', 'controls-data', 'controls'],
            $this->scripts("@include('ui::partials.controls-scripts', ['module' => true, 'families' => ['data']])"),
        );
        self::assertSame(
            ['controls-core', 'controls-menu', 'controls-data', 'controls'],
            $this->scripts("@include('ui::partials.controls-scripts', ['families' => ['data', 'menu', 'nope']])"),
            'families keep the load order of the kit and an unknown name is dropped',
        );
    }

    public function test_the_admin_shell_loads_the_fields_and_data_families_through_the_partial(): void
    {
        $shell = (string) file_get_contents(self::projectPath(
            'app/Core/Modules/Admin/Resources/views/ui/shell-chrome.blade.php',
        ));

        self::assertStringContainsString(
            "@include('ui::partials.controls-scripts', ['module' => true, 'families' => ['data', 'fields']])",
            $shell,
        );
        self::assertStringNotContainsString('kit/controls', $shell, 'a controls file is loaded by hand');
        foreach (['data-display.css', 'duration-field.css'] as $sheet) {
            self::assertStringContainsString('kit/css/components/' . $sheet, $shell);
        }
    }

    /** @return list<string> script names in the order the partial prints them */
    private function scripts(string $markup): array
    {
        $blade = new Blade([$this->tmp . '/main'], $this->tmp . '/cache');
        $blade->addNamespace(UIKitServiceProvider::VIEW_NAMESPACE, self::projectPath('app/Core/UI/Resources/views'));
        $blade->directive(
            'at',
            static fn(string $expression): string => "<?php echo '[' . [{$expression}][0] . ']'; ?>",
        );
        file_put_contents($this->tmp . '/main/probe.blade.php', $markup);

        preg_match_all('#\[Core/UI/Resources/assets/kit/([a-z-]+)\.js\]#', $blade->render('probe'), $found);

        return $found[1];
    }
}
