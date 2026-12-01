<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Auth;

use Exception;
use Flute\Admin\Packages\Backup\Services\BackupArchiver;
use Flute\Admin\Packages\Backup\Services\BackupFilenameParser;
use Flute\Admin\Packages\Backup\Services\BackupRestorer;
use Flute\Core\Modules\Auth\Services\OwnerRecovery;
use Flute\Core\Storage\LocalStorageDisk;
use Flute\Core\Support\FileUploader;
use Flute\Tests\Support\IntegrationTestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use ZipArchive;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class OwnerRecoveryProofPathTest extends IntegrationTestCase
{
    private string $scratch = '';

    private string $deep = '';

    private int $depth = 0;

    protected function setUp(): void
    {
        parent::setUp();
        @unlink(OwnerRecovery::path());
        $this->bootApp();
        $this->scratch = path('storage/app/temp/phpunit-proof-' . bin2hex(random_bytes(4)));
        $this->deep = $this->scratch . '/deep/er';
        mkdir($this->deep, 0o755, true);
        $this->depth =
            substr_count(trim(substr((string) realpath($this->deep), strlen((string) realpath(BASE_PATH))), '/'), '/')
            + 1;
    }

    protected function tearDown(): void
    {
        @unlink(OwnerRecovery::path());
        if ($this->scratch !== '' && is_dir($this->scratch)) {
            exec('rm -rf ' . escapeshellarg($this->scratch));
        }
        parent::tearDown();
    }

    public function test_the_proof_file_sits_at_the_site_root_under_a_fixed_name(): void
    {
        self::assertSame(
            rtrim(str_replace('\\', '/', (string) realpath(BASE_PATH)), '/') . '/flute-recovery.txt',
            str_replace('\\', '/', (string) realpath(dirname(OwnerRecovery::path()))) . '/'
                . basename(OwnerRecovery::path()),
        );
        self::assertFileExists(dirname(OwnerRecovery::path()) . '/composer.json');
        self::assertSame(realpath(BASE_PATH), realpath($this->deep . '/' . str_repeat('../', $this->depth)));
    }

    public function test_an_archive_cannot_climb_into_the_site_root(): void
    {
        $uploader = app(FileUploader::class);

        foreach ([
            '../flute-recovery.txt',
            str_repeat('../', $this->depth) . 'flute-recovery.txt',
            str_repeat('..\\', $this->depth) . 'flute-recovery.txt',
            '/' . ltrim(OwnerRecovery::path(), '/'),
            'deep/' . str_repeat('../', $this->depth + 1) . 'flute-recovery.txt',
        ] as $entry) {
            $refused = false;
            try {
                $uploader->safeExtractZip($this->zip([$entry]), $this->deep);
            } catch (Exception) {
                $refused = true;
            }

            self::assertTrue($refused, $entry);
            self::assertFileDoesNotExist(OwnerRecovery::path(), $entry);
        }
    }

    public function test_a_storage_disk_refuses_to_climb_and_writes_only_under_its_root(): void
    {
        $disks = [
            'deep' => new LocalStorageDisk($this->deep, ''),
            'private' => fs()->disk('private'),
        ];

        foreach ($disks as $label => $disk) {
            self::assertNotNull($disk, $label);
            $escape = str_repeat('../', $label === 'deep' ? $this->depth : 3) . 'flute-recovery.txt';

            foreach (['../flute-recovery.txt', $escape, 'a/../' . $escape] as $name) {
                $refused = false;
                try {
                    $disk->put($name, 'CODE-CODE-CODE-CODE');
                } catch (InvalidArgumentException) {
                    $refused = true;
                }

                self::assertTrue($refused, $label . ' ' . $name);
                self::assertFileDoesNotExist(OwnerRecovery::path(), $label . ' ' . $name);
            }

            $name = 'phpunit-proof-' . bin2hex(random_bytes(3)) . '/flute-recovery.txt';
            self::assertTrue($disk->put($name, 'CODE-CODE-CODE-CODE'), $label);
            self::assertTrue($disk->exists($name), $label);
            self::assertFileDoesNotExist(OwnerRecovery::path(), $label);
            $disk->deleteDirectory(dirname($name));
        }
    }

    public function test_a_restore_into_the_site_root_never_leaves_the_proof_file(): void
    {
        $zip = $this->zip(['flute-recovery.txt']);
        $backups = $this->scratch . '/backups';
        mkdir($backups);
        rename($zip, $backups . '/cms_site_2026-01-01_00-00-00.zip');

        app(FileUploader::class)->safeExtractZip($backups . '/cms_site_2026-01-01_00-00-00.zip', $this->deep);
        self::assertFileExists($this->deep . '/flute-recovery.txt', 'the archive does carry the name');

        ( new BackupRestorer($backups, new BackupArchiver(), new BackupFilenameParser()) )->restoreFromZip(
            'cms_site_2026-01-01_00-00-00.zip',
        );

        self::assertFileDoesNotExist(OwnerRecovery::path());
    }

    /** @param list<string> $entries */
    private function zip(array $entries): string
    {
        $zip = $this->scratch . '/a-' . bin2hex(random_bytes(4)) . '.zip';
        $archive = new ZipArchive();
        $archive->open($zip, ZipArchive::CREATE);
        foreach ($entries as $entry) {
            $archive->addFromString($entry, 'CODE-CODE-CODE-CODE');
        }
        $archive->close();

        return $zip;
    }
}
