<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Update;

use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\Filesystem\Filesystem;

final class MaintenanceGateTest extends FluteTestCase
{
    private string $base;

    protected function setUp(): void
    {
        require_once self::projectPath('bootstrap/maintenance-gate.php');
        $this->base = sys_get_temp_dir() . '/flute-gate-' . bin2hex(random_bytes(6)) . '/';
        mkdir($this->base . 'vendor', 0o755, true);
        mkdir($this->base . 'storage/app', 0o755, true);
        mkdir($this->base . 'public', 0o755, true);
        file_put_contents($this->base . 'vendor/autoload.php', '<?php');
    }

    protected function tearDown(): void
    {
        ( new Filesystem() )->remove($this->base);
    }

    public function test_the_site_stays_closed_while_the_updating_process_is_alive(): void
    {
        $this->flag(['pid' => getmypid()]);

        self::assertTrue($this->gate());
        self::assertFileExists($this->base . 'storage/app/.maintenance-composer');
    }

    public function test_a_forced_flag_keeps_the_site_closed(): void
    {
        $this->flag(['pid' => 999_999_9, 'force' => true]);

        self::assertTrue($this->gate());
    }

    public function test_a_flag_left_by_a_finished_process_is_cleared(): void
    {
        $this->flag(['pid' => 999_999_9]);

        self::assertFalse($this->gate());
        self::assertFileDoesNotExist($this->base . 'storage/app/.maintenance-composer');
    }

    /** @param array<string, mixed> $payload */
    private function flag(array $payload): void
    {
        file_put_contents(
            $this->base . 'storage/app/.maintenance-composer',
            json_encode($payload + ['started_at' => date(DATE_ATOM)]),
        );
        file_put_contents($this->base . 'public/.maintenance-composer', '1');
    }

    private function gate(): bool
    {
        ob_start();
        $closed = @flute_maintenance_gate($this->base);
        ob_end_clean();

        return $closed;
    }
}
