<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Console;

use Flute\Core\Modules\Installer\Services\InstallerConfig;
use Flute\Core\Services\ConfigurationService;
use Flute\Tests\Unit\Core\Console\Fixtures\CountingQueueWorker;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

final class QueueWorkCommandInstallTest extends TestCase
{
    private string $configDir;

    protected function setUp(): void
    {
        $this->configDir = sys_get_temp_dir() . '/flute-queue-install-' . bin2hex(random_bytes(6));
        mkdir($this->configDir, 0o755, true);
    }

    protected function tearDown(): void
    {
        ( new Filesystem() )->remove($this->configDir);
    }

    public function test_a_site_not_yet_installed_is_waited_for_without_errors_or_jobs(): void
    {
        $this->writeInstalled(false);
        $worker = $this->worker();
        $tester = new CommandTester($worker);

        self::assertSame(0, $tester->execute(['--once' => true]));
        self::assertSame('', $tester->getDisplay());
        self::assertSame(0, $worker->jobsAsked);
    }

    public function test_the_install_ends_a_worker_that_booted_before_it(): void
    {
        $this->writeInstalled(false);
        $worker = $this->worker();
        $this->writeInstalled(true);
        $tester = new CommandTester($worker);

        $started = microtime(true);
        self::assertSame(0, $tester->execute(['--sleep' => '30']));

        self::assertLessThan(5.0, microtime(true) - $started, 'did not sit out the sleep');
        self::assertSame(0, $worker->jobsAsked);
        self::assertStringContainsString('now installed', $tester->getDisplay());
        self::assertStringNotContainsString('ERROR', $tester->getDisplay());
    }

    public function test_an_installed_site_has_its_jobs_worked(): void
    {
        $this->writeInstalled(true);
        $worker = $this->worker();

        self::assertSame(0, ( new CommandTester($worker) )->execute(['--once' => true]));
        self::assertSame(1, $worker->jobsAsked);
    }

    private function writeInstalled(bool $finished): void
    {
        file_put_contents(
            $this->configDir . '/installer.php',
            "<?php\n\nreturn ['finished' => " . var_export($finished, true) . "];\n",
        );
    }

    private function worker(): CountingQueueWorker
    {
        return new CountingQueueWorker(new InstallerConfig(new ConfigurationService($this->configDir)));
    }
}
