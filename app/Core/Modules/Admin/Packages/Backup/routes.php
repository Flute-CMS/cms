<?php

declare(strict_types = 1);

use Flute\Admin\Packages\Backup\Controllers\BackupDownloadController;
use Flute\Admin\Packages\Backup\Pages\BackupListPage;
use Flute\Core\Router\Router;

// Download is a separate stream route because a file body cannot ride the
// action wire — the row action redirects here.
Router::page('/admin/backups', BackupListPage::class);

router()
    ->get('admin/backup/download', [BackupDownloadController::class, 'download'])
    ->middleware(['can:admin.boss', 'elevated'])
    ->name('admin.backup.download');
