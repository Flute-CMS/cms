<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Backup\Services\BackupService;
use Flute\Tests\Support\FluteTestCase;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;
use ZipArchive;

final class BackupFullArchiveTest extends FluteTestCase
{
    private string $base;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/flute-full-backup-' . bin2hex(random_bytes(6));
        mkdir($this->base . '/backup', 0o755, true);
        mkdir($this->base . '/config', 0o755, true);
        file_put_contents($this->base . '/config/app.php', '<?php return [];');
    }

    protected function tearDown(): void
    {
        ( new Filesystem() )->remove($this->base);
    }

    public function test_a_full_backup_carries_the_database_dump_next_to_the_files(): void
    {
        touch($this->base . '/backup/.dump-0123456789ab.sql');

        $filename = $this->service(null)->backupFull();

        $zip = new ZipArchive();
        self::assertTrue($zip->open($this->base . '/backup/' . $filename));
        self::assertSame(
            '-- mode 600',
            $zip->getFromName('database.sql'),
            'the dump is owner-only before it is written',
        );
        self::assertSame('<?php return [];', $zip->getFromName('config/app.php'));
        $zip->close();

        self::assertSame([$filename], $this->leftInBackupDir());
        self::assertSame(0o600, fileperms($this->base . '/backup/' . $filename) & 0o777);
    }

    public function test_a_failed_dump_leaves_no_archive_behind(): void
    {
        try {
            $this->service('Access denied for user')->backupFull();
            self::fail('The dump failure must propagate.');
        } catch (RuntimeException $e) {
            self::assertSame('Access denied for user', $e->getMessage());
        }

        self::assertSame([], $this->leftInBackupDir());
    }

    /** @return list<string> */
    private function leftInBackupDir(): array
    {
        return array_values(array_diff(scandir($this->base . '/backup') ?: [], ['.', '..']));
    }

    private function service(?string $failure): BackupService
    {
        return new class($this->base, $failure) extends BackupService {
            // The parent constructor reaches for the container and the real storage folder.
            public function __construct(
                private string $base,
                private ?string $failure,
            ) {
                $this->backupPath = $base . '/backup';
            }

            protected function fullBackupSources(): array
            {
                return ['config' => $this->base . '/config'];
            }

            protected function dumpDatabase(string $target): void
            {
                if ($this->failure !== null) {
                    throw new RuntimeException($this->failure);
                }

                clearstatcache();
                file_put_contents($target, sprintf('-- mode %o', fileperms($target) & 0o777));
            }
        };
    }
}
