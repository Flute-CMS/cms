<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Privacy;

use Flute\Core\Privacy\Support\GdprPaths;
use Flute\Tests\Support\FluteTestCase;

/**
 * Per-user, token-scoped, sanitised export filename under the local storage tree.
 */
final class GdprPathsTest extends FluteTestCase
{
    public function test_export_file_is_scoped_by_user_and_token(): void
    {
        $path = GdprPaths::exportFile(42, 'tok123');

        self::assertStringEndsWith('/42-tok123.json', $path);
        self::assertStringContainsString(GdprPaths::EXPORT_SUBDIR, $path);
    }

    public function test_export_file_strips_unsafe_token_characters(): void
    {
        $path = GdprPaths::exportFile(5, '../../etc/passwd');

        self::assertStringEndsWith('/5-etcpasswd.json', $path);
        self::assertStringNotContainsString('..', basename($path));
    }

    public function test_blank_token_falls_back_to_placeholder(): void
    {
        $path = GdprPaths::exportFile(8, '!!!');

        self::assertStringEndsWith('/8-export.json', $path);
    }

    public function test_delete_exports_removes_only_that_users_archives_and_stamp(): void
    {
        GdprPaths::ensureExportDir();
        $own = GdprPaths::exportFile(987_004, 'abc123');
        $stamp = GdprPaths::requestStamp(987_004);
        $other = GdprPaths::exportFile(9_870_040, 'abc123');
        file_put_contents($own, '{}');
        file_put_contents($other, '{}');
        touch($stamp);

        try {
            GdprPaths::deleteExports(987_004);

            self::assertFileDoesNotExist($own);
            self::assertFileDoesNotExist($stamp);
            self::assertFileExists($other);
        } finally {
            @unlink($own);
            @unlink($other);
            @unlink($stamp);
        }
    }
}
