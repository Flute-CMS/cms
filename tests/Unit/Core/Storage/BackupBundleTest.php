<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Storage;

use Flute\Admin\Packages\Backup\Services\BackupArchiver;
use Flute\Core\Console\Command\BackupCreateCommand;
use Flute\Core\Storage\StorageManager;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use ZipArchive;

final class BackupBundleTest extends FluteTestCase
{
    private string $base;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/flute-bundle-' . bin2hex(random_bytes(6)) . '/';
        mkdir($this->base . 'config', 0o755, true);
        mkdir($this->base . 'storage/app/private/tickets', 0o755, true);
        mkdir($this->base . 'site/.git/objects', 0o755, true);
        file_put_contents($this->base . 'config/app.php', "<?php return ['key' => 'k'];");
        file_put_contents($this->base . 'storage/app/private/tickets/a.txt', 'attachment');
        file_put_contents($this->base . 'site/index.php', '<?php');
        file_put_contents($this->base . 'site/.git/objects/x', 'object');
    }

    protected function tearDown(): void
    {
        ( new Filesystem() )->remove($this->base);
    }

    public function test_cli_bundle_carries_the_key_and_private_files_and_says_it_is_secret(): void
    {
        $storage = new StorageManager([
            'disks' => [
                'out' => ['driver' => 'local', 'root' => $this->base . 'out', 'url' => ''],
            ],
        ], $this->base);
        $tester = new CommandTester(new BackupCreateCommand($storage, $this->base));

        self::assertSame(0, $tester->execute(['--disk' => 'out', '--no-db' => true]));

        $bundle = glob($this->base . 'out/backups/*/')[0];
        $zip = new ZipArchive();
        self::assertTrue($zip->open($bundle . 'files.zip'));
        self::assertSame("<?php return ['key' => 'k'];", $zip->getFromName('config/app.php'));
        self::assertSame('attachment', $zip->getFromName('storage/app/private/tickets/a.txt'));
        $zip->close();

        self::assertSame(0o600, fileperms($bundle . 'files.zip') & 0o777);
        $manifest = json_decode((string) file_get_contents($bundle . 'manifest.json'), true);
        self::assertStringContainsString('app.key', $manifest['files']['secret']);
    }

    public function test_admin_archives_are_private_and_skip_git_metadata(): void
    {
        ( new BackupArchiver() )->createZipFromDirectory($this->base . 'site', $this->base . 'site.zip');

        self::assertSame(0o600, fileperms($this->base . 'site.zip') & 0o777);
        $zip = new ZipArchive();
        self::assertTrue($zip->open($this->base . 'site.zip'));
        self::assertNotFalse($zip->locateName('site/index.php'));
        self::assertFalse($zip->locateName('site/.git/objects/x'));
        $zip->close();
    }
}
