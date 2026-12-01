<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ConcurrentMigrateTest extends IntegrationTestCase
{
    public function test_two_runners_at_once_apply_a_migration_once_and_neither_fails(): void
    {
        $this->bootApp();
        $suffix = bin2hex(random_bytes(4));
        $table = "phpunit_race_{$suffix}";
        $dir = path("storage/app/tmp/phpunit_race_{$suffix}");
        mkdir($dir, 0o775, true);
        file_put_contents($dir . "/20260101.000001_0_race_{$suffix}.php", <<<PHP
            <?php

            use Cycle\\Migrations\\Migration;

            class Race{$suffix} extends Migration
            {
                public function up(): void
                {
                    sleep(1);
                    \$this->table('{$table}')->addColumn('id', 'primary')->create();
                }

                public function down(): void
                {
                    \$this->table('{$table}')->drop();
                }
            }
            PHP);

        $script = $dir . '-run.php';
        file_put_contents($script, <<<'PHP'
            <?php
            define('FLUTE_START', microtime(true));
            define('BASE_PATH', $argv[1]);
            require BASE_PATH . 'bootstrap/app.php';
            try {
                echo json_encode(app(Flute\Core\Database\DatabaseConnection::class)->runMigrations($argv[2]));
            } catch (Throwable $e) {
                echo 'failed: ' . $e->getMessage();
            }
            PHP);

        try {
            $runners = [];
            $pipes = [];
            for ($i = 0; $i < 2; $i++) {
                $runners[] = proc_open(
                    [PHP_BINARY, $script, BASE_PATH, $dir],
                    [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'a']],
                    $pipes[$i],
                    BASE_PATH,
                );
            }
            $outputs = [];
            foreach ($runners as $i => $runner) {
                $outputs[] = stream_get_contents($pipes[$i][1]);
                proc_close($runner);
            }
            sort($outputs);

            self::assertSame(['["race_' . $suffix . '"]', '[]'], $outputs);
        } finally {
            db()->query('DROP TABLE IF EXISTS `' . db()->getPrefix() . $table . '`');
            db()->query('DELETE FROM `' . db()->getPrefix() . "migrations` WHERE `migration` LIKE '%{$suffix}%'");
            array_map('unlink', glob($dir . '/*') ?: []);
            @unlink($script);
            @rmdir($dir);
        }
    }
}
