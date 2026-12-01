<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Backup\Controllers;

use Flute\Admin\Packages\Backup\Services\BackupService;
use Flute\Core\Support\BaseController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Throwable;

/**
 * GET stream for a ZIP backup download; the row action redirects here, since a file body cannot ride the JSON wire.
 *
 * Failures are a 404 that leaks no path; BackupService validates the filename (traversal-safe, .zip only).
 */
class BackupDownloadController extends BaseController
{
    protected BackupService $backupService;

    public function __construct(BackupService $backupService)
    {
        $this->backupService = $backupService;
    }

    public function download(): Response
    {
        $filename = request()->input('filename');

        if (!is_string($filename) || $filename === '') {
            return response()->json(['error' => __('admin-backup.errors.backup_not_found')], 404);
        }

        try {
            $path = $this->backupService->getBackupPath($filename);

            $response = new BinaryFileResponse($path);
            $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, basename($path));

            return $response;
        } catch (Throwable $e) {
            logs('backup')->warning('Backup download failed: ' . $e->getMessage(), ['exception' => $e]);

            return response()->json(['error' => __('admin-backup.errors.backup_not_found')], 404);
        }
    }
}
