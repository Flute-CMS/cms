<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use Flute\Admin\Packages\Backup\Handlers\DownloadBackupAction;
use Flute\Admin\UI\PageContext;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use ZipArchive;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class DownloadBackupActionTest extends IntegrationTestCase
{
    public function test_a_zip_backup_redirects_to_its_stream_route(): void
    {
        $this->bootApp('/');
        $dir = storage_path('backup');
        if (!is_dir($dir)) {
            mkdir($dir, 0o775, true);
        }
        $name = 'cms_download_probe_' . bin2hex(random_bytes(4)) . '.zip';
        $zip = new ZipArchive();
        $zip->open($dir . '/' . $name, ZipArchive::CREATE);
        $zip->addFromString('probe.txt', 'probe');
        $zip->close();

        try {
            $result = ( new DownloadBackupAction() )(new PageContext(['id' => $name], [], static fn(): bool => true));

            self::assertTrue($result->isOk());
            self::assertStringContainsString(
                '/admin/backup/download?filename=' . $name,
                (string) $result->getRedirect(),
            );
        } finally {
            @unlink($dir . '/' . $name);
        }
    }
}
