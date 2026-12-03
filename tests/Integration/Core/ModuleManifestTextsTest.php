<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Admin\Packages\Modules\Support\ManifestTexts;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Filesystem\Filesystem;

/**
 * A module named by translation keys in its manifest is listed by name while off: its texts load without a boot.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ModuleManifestTextsTest extends IntegrationTestCase
{
    private string $root;

    public function test_an_inactive_module_named_by_keys_is_shown_translated(): void
    {
        $this->bootApp();
        $this->root = sys_get_temp_dir() . '/flute-manifest-' . bin2hex(random_bytes(4));
        $lang = $this->root . '/Probe/Resources/lang/' . app()->getLang();
        mkdir($lang, 0o777, true);
        file_put_contents(
            $lang . '/phpunitprobe.php',
            "<?php\n\nreturn ['name' => 'Probe shop', 'description' => 'Sells probes'];\n",
        );

        $module = new ModuleInformation(
            '{"name": "phpunitprobe.name", "description": "phpunitprobe.description"}',
            'Probe',
        );
        $module->status = ModuleManager::NOTINSTALLED;

        self::assertSame(
            'phpunitprobe.name',
            __($module->name),
            'nothing has loaded the texts of a module that is off',
        );

        ManifestTexts::load([$module], $this->root);

        self::assertSame('Probe shop', __($module->name));
        self::assertSame('Sells probes', __($module->description));
    }

    public function test_a_lang_file_of_a_module_that_is_off_is_never_run_as_code(): void
    {
        $this->bootApp();
        $this->root = sys_get_temp_dir() . '/flute-manifest-' . bin2hex(random_bytes(4));
        $lang = $this->root . '/Probe/Resources/lang/' . app()->getLang();
        mkdir($lang, 0o777, true);
        $mark = $this->root . '/ran';

        foreach ([
            "touch('{$mark}');\nreturn ['name' => 'Ran'];",
            "return ['name' => 'touch'('{$mark}')];",
            "return ['name' => `touch {$mark}`];",
            "return ['name' => \"x{\$_SERVER['PHP_SELF']}\"];",
            "return ['name' => PHP_VERSION];",
        ] as $i => $code) {
            file_put_contents("{$lang}/phpunitcode{$i}.php", "<?php\n\ndeclare(strict_types = 1);\n\n{$code}\n");
            $module = new ModuleInformation('{"name": "phpunitcode' . $i . '.name", "description": ""}', 'Probe');
            $module->status = ModuleManager::NOTINSTALLED;

            ManifestTexts::load([$module], $this->root);

            self::assertSame("phpunitcode{$i}.name", __($module->name), $code);
        }
        self::assertFileDoesNotExist($mark);

        file_put_contents(
            $lang . '/phpunitplain.php',
            "<?php\n\ndeclare(strict_types = 1);\n\n// Texts\nreturn array('name' => 'Plain ' . 'shop', 'on' => true, 'n' => -1);\n",
        );
        $module = new ModuleInformation('{"name": "phpunitplain.name", "description": ""}', 'Probe');
        $module->status = ModuleManager::NOTINSTALLED;
        ManifestTexts::load([$module], $this->root);
        self::assertSame('Plain shop', __($module->name));
    }

    protected function tearDown(): void
    {
        if (isset($this->root)) {
            ( new Filesystem() )->remove($this->root);
        }

        parent::tearDown();
    }
}
