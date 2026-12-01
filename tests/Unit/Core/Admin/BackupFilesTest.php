<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Backup\Queries\BackupListQuery;
use Flute\Admin\Packages\Backup\Services\BackupArchiver;
use Flute\Admin\Packages\Backup\Services\BackupFilenameParser;
use Flute\Admin\Packages\Backup\Services\BackupService;
use Flute\Admin\UI\Table\TableState;
use Flute\Tests\Support\FluteTestCase;
use ReflectionClass;
use Symfony\Component\Filesystem\Filesystem;
use ZipArchive;

final class BackupFilesTest extends FluteTestCase
{
    private string $base;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/flute-backup-files-' . bin2hex(random_bytes(6));
        mkdir($this->base . '/outside', 0o755, true);
        mkdir($this->base . '/backup/inner', 0o755, true);
        file_put_contents($this->base . '/outside/keep.txt', 'keep');
        file_put_contents($this->base . '/backup/inner/a.txt', 'a');
    }

    protected function tearDown(): void
    {
        ( new Filesystem() )->remove($this->base);
    }

    public function test_a_module_name_with_underscores_survives_the_round_trip(): void
    {
        $parser = new BackupFilenameParser();
        $parts = $parser->parseBackupFilename('module_Example_Shop_2024-01-05_12-30-00.zip');

        self::assertSame(['module', 'Example_Shop'], [$parts['type'], $parts['name']]);
        self::assertSame(strtotime('2024-01-05 12:30:00'), $parts['date']);
        self::assertSame('Example', $parser->parseBackupFilename('module_Example_2024-01-05_12-30-00.zip')['name']);
    }

    public function test_a_folder_backup_is_dated_by_its_name(): void
    {
        $parser = new BackupFilenameParser();
        $expected = strtotime('2026-12-01 02:15:30');

        foreach (['Rules-2026-12-01-021530', 'cms_2026-12-01_02-15-30', '2026-12-01-021530-ab12cd34'] as $name) {
            self::assertSame($expected, $parser->extractDateFromDirBackup($name, __DIR__), $name);
        }
    }

    public function test_the_newest_backup_is_listed_first(): void
    {
        $backups = [['filename' => 'old', 'date' => 1], ['filename' => 'new', 'date' => 2]];
        $query = new BackupListQuery(( new ReflectionClass(BackupService::class) )->newInstanceWithoutConstructor());

        self::assertSame(
            ['new', 'old'],
            array_column($query->paginate(TableState::fromQuery([]), $backups)['rows'], 'id'),
        );
    }

    public function test_deleting_a_backup_folder_never_follows_a_link_out_of_it(): void
    {
        symlink($this->base . '/outside/keep.txt', $this->base . '/backup/inner/file-link');
        symlink($this->base . '/outside', $this->base . '/backup/dir-link');

        self::assertTrue(( new BackupArchiver() )->deleteDirectory($this->base . '/backup'));

        self::assertDirectoryDoesNotExist($this->base . '/backup');
        self::assertSame('keep', file_get_contents($this->base . '/outside/keep.txt'));
    }

    /** A replaced linked module is kept with its links; restoring that copy brings them back, not empty folders. */
    public function test_restoring_a_folder_backup_keeps_its_links_and_writes_through_none(): void
    {
        $inner = $this->base . '/backup/inner';
        symlink($this->base . '/outside', $inner . '/assets');
        symlink($this->base . '/outside/keep.txt', $inner . '/file-link');
        symlink($this->base . '/missing', $inner . '/dangling');
        mkdir($this->base . '/live');
        symlink($this->base . '/outside/keep.txt', $this->base . '/live/a.txt');

        ( new BackupArchiver() )->copyDirectory($inner, $this->base . '/live');

        self::assertSame($this->base . '/outside', readlink($this->base . '/live/assets'));
        self::assertSame($this->base . '/outside/keep.txt', readlink($this->base . '/live/file-link'));
        self::assertSame($this->base . '/missing', readlink($this->base . '/live/dangling'));
        self::assertFalse(is_link($this->base . '/live/a.txt'));
        self::assertSame('a', file_get_contents($this->base . '/live/a.txt'));
        self::assertSame('keep', file_get_contents($this->base . '/outside/keep.txt'));
    }

    public function test_archive_entries_are_named_relative_to_a_non_canonical_source_path(): void
    {
        $zipPath = $this->base . '/out.zip';
        $zip = new ZipArchive();
        self::assertTrue($zip->open($zipPath, ZipArchive::CREATE));
        ( new BackupArchiver() )->addDirectoryToZip($zip, $this->base . '/backup/../backup', 'app/Example');
        $zip->close();

        $zip->open($zipPath);
        self::assertSame('a', $zip->getFromName('app/Example/inner/a.txt'));
        $zip->close();
    }
}
