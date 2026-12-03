<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Console;

use Flute\Core\Console\Command\InstallResetCommand;
use Flute\Core\Services\ConfigurationService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

final class InstallResetCommandTest extends TestCase
{
    private string $baseDir;

    private string $configDir;

    private string $storageDir;

    protected function setUp(): void
    {
        $this->baseDir = sys_get_temp_dir() . '/flute-install-reset-' . bin2hex(random_bytes(6));
        $this->configDir = $this->baseDir . '/config';
        $this->storageDir = $this->baseDir . '/storage';

        mkdir($this->configDir, 0o755, true);
        mkdir($this->storageDir . '/app/views', 0o755, true);

        file_put_contents($this->configDir . '/app.php', "<?php\n\nreturn ['name' => 'My Site'];\n");
        file_put_contents($this->configDir . '/installer.php', "<?php\n\nreturn ['finished' => true, 'step' => 6];\n");

        file_put_contents($this->storageDir . '/.installed', (string) time());
        file_put_contents($this->storageDir . '/app/views/compiled.php', '<?php // compiled view');
    }

    protected function tearDown(): void
    {
        ( new Filesystem() )->remove($this->baseDir);
    }

    public function test_refuses_without_force_flag(): void
    {
        $tester = $this->makeTester();

        $exitCode = $tester->execute(['site-name' => 'My Site']);

        self::assertSame(1, $exitCode);
        self::assertStringContainsString('--force', $tester->getDisplay());
        self::assertFileExists($this->storageDir . '/.installed');
        self::assertTrue($this->installerFinished());
    }

    public function test_refuses_with_wrong_site_name(): void
    {
        $tester = $this->makeTester();

        $exitCode = $tester->execute(['site-name' => 'Wrong Site', '--force' => true]);

        self::assertSame(1, $exitCode);
        self::assertStringContainsString('does not match', (string) preg_replace('/\s+/', ' ', $tester->getDisplay()));
        self::assertFileExists($this->storageDir . '/.installed');
        self::assertTrue($this->installerFinished());
    }

    public function test_refuses_when_configured_site_name_is_empty(): void
    {
        file_put_contents($this->configDir . '/app.php', "<?php\n\nreturn ['name' => ''];\n");

        $tester = $this->makeTester();

        $exitCode = $tester->execute(['site-name' => '', '--force' => true]);

        self::assertSame(1, $exitCode);
        self::assertFileExists($this->storageDir . '/.installed');
    }

    public function test_resets_with_force_and_matching_site_name(): void
    {
        $tester = $this->makeTester();

        $exitCode = $tester->execute(['site-name' => 'My Site', '--force' => true]);

        self::assertSame(0, $exitCode);
        self::assertFileDoesNotExist($this->storageDir . '/.installed');
        self::assertFalse($this->installerFinished());
        self::assertFileDoesNotExist($this->storageDir . '/app/views/compiled.php');
        self::assertStringContainsString('installer.finished = false', $tester->getDisplay());
    }

    private function makeTester(): CommandTester
    {
        $command = new InstallResetCommand(new ConfigurationService($this->configDir), $this->storageDir);

        return new CommandTester($command);
    }

    private function installerFinished(): bool
    {
        $installer = require $this->configDir . '/installer.php';

        return (bool) ( $installer['finished'] ?? false );
    }
}
