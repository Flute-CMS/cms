<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Installer;

use Flute\Core\Modules\Installer\Services\InstallerConfig;
use Flute\Core\Services\ConfigurationService;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

final class InstallerConfigTest extends FluteTestCase
{
    public function test_config_values_are_sanitized_when_installer_config_is_incomplete_or_malformed(): void
    {
        $config = new InstallerConfig($this->configuration([
            'finished' => 'false',
            'step' => ['not-a-step'],
            'params' => 'not-an-array',
        ]));

        self::assertFalse($config->isInstalled());
        self::assertSame([], $config->done());
        self::assertSame([], $config->getParams());
        self::assertSame('fallback', $config->getParams('missing', 'fallback'));
    }

    public function test_a_finished_stage_is_remembered_once(): void
    {
        $dir = $this->tempDir();
        file_put_contents($dir . '/installer.php', "<?php\nreturn [];\n");
        $config = new InstallerConfig(new ConfigurationService($dir));

        $config->markDone('database');
        $config->markDone('schema');
        $config->markDone('database');

        self::assertSame(['database', 'schema'], ( new InstallerConfig(new ConfigurationService($dir)) )->done());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_mark_as_installed_uses_injected_config_service_and_repairs_malformed_installer_config(): void
    {
        $dir = $this->tempDir();
        file_put_contents($dir . '/installer.php', "<?php\nreturn 'broken';\n");
        mkdir($dir . '/storage');
        $GLOBALS['installer_config_base'] = $dir;
        require_once __DIR__ . '/Fixtures/storage.php';

        $config = new InstallerConfig(new ConfigurationService($dir));
        $config->markAsInstalled();

        self::assertSame(['finished' => true], require $dir . '/installer.php');
        self::assertFileExists($dir . '/storage/.installed');
    }

    private function configuration(array $installer): ConfigurationService
    {
        $dir = $this->tempDir();
        file_put_contents($dir . '/installer.php', "<?php\nreturn " . var_export($installer, true) . ";\n");

        return new ConfigurationService($dir);
    }

    private function tempDir(): string
    {
        $dir = str_replace(
            '\\',
            '/',
            sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'flute-installer-config-' . bin2hex(random_bytes(6)),
        );
        mkdir($dir, 0o777, true);

        return $dir;
    }
}
