<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Storage;

use Flute\Core\Storage\Backup\BackupManifest;
use Flute\Tests\Support\FluteTestCase;

/**
 * Captures env KEYS only, never values: the manifest must be secret-safe.
 */
final class BackupManifestTest extends FluteTestCase
{
    private string $base;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/flute_backup_' . bin2hex(random_bytes(6)) . '/';
        mkdir($this->base . 'public/assets/uploads', 0o775, true);

        file_put_contents($this->base . 'public/assets/uploads/a.png', 'x');
        file_put_contents($this->base . 'public/assets/uploads/b.webp', 'y');

        file_put_contents(
            $this->base . '.env',
            "# comment\nAPP_KEY=super-secret-value\nDB_PASSWORD=hunter2\nEMPTY_LINE=\n\n",
        );

        file_put_contents($this->base . 'composer.lock', json_encode([
            'packages' => [
                ['name' => 'vendor/pkg', 'version' => '1.2.3'],
                ['name' => 'other/lib', 'version' => '4.5.6'],
            ],
        ]));
    }

    protected function tearDown(): void
    {
        $this->removeDir(rtrim($this->base, '/'));
    }

    public function test_manifest_has_all_sections(): void
    {
        $manifest = ( new BackupManifest($this->base) )->build();

        self::assertArrayHasKey('meta', $manifest);
        self::assertArrayHasKey('database', $manifest);
        self::assertArrayHasKey('uploads', $manifest);
        self::assertArrayHasKey('env_keys', $manifest);
        self::assertArrayHasKey('composer', $manifest);
    }

    public function test_uploads_are_listed_relative(): void
    {
        $uploads = ( new BackupManifest($this->base) )->build()['uploads'];

        self::assertSame(2, $uploads['count']);
        self::assertContains('public/assets/uploads/a.png', $uploads['files']);
        self::assertContains('public/assets/uploads/b.webp', $uploads['files']);
        self::assertFalse($uploads['truncated']);
    }

    public function test_a_large_uploads_folder_is_counted_but_not_listed_whole(): void
    {
        for ($i = 0; $i < 1000; $i++) {
            touch($this->base . 'public/assets/uploads/f' . $i . '.png');
        }

        $uploads = ( new BackupManifest($this->base) )->build()['uploads'];

        self::assertSame(1002, $uploads['count']);
        self::assertCount(1000, $uploads['files']);
        self::assertTrue($uploads['truncated']);
    }

    public function test_env_keys_are_captured_without_values(): void
    {
        $keys = ( new BackupManifest($this->base) )->build()['env_keys'];

        self::assertContains('APP_KEY', $keys);
        self::assertContains('DB_PASSWORD', $keys);
        // Values must NEVER leak into the manifest.
        $encoded = json_encode($keys);
        self::assertStringNotContainsString('super-secret-value', (string) $encoded);
        self::assertStringNotContainsString('hunter2', (string) $encoded);
    }

    public function test_composer_section_has_hash_and_packages(): void
    {
        $composer = ( new BackupManifest($this->base) )->build()['composer'];

        self::assertNotNull($composer['lock_hash']);
        self::assertSame('1.2.3', $composer['packages']['vendor/pkg']);
        self::assertSame('4.5.6', $composer['packages']['other/lib']);
    }

    public function test_database_section_reflects_override(): void
    {
        $manifest = ( new BackupManifest($this->base) )->build([
            'database' => ['file' => 'backups/x/database.sql', 'dumped' => true],
        ]);

        self::assertTrue($manifest['database']['dumped']);
        self::assertSame('backups/x/database.sql', $manifest['database']['file']);
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = scandir($dir) ?: [];
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            is_dir($path) ? $this->removeDir($path) : @unlink($path);
        }
        @rmdir($dir);
    }
}
