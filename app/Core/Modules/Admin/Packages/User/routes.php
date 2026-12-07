<?php

declare(strict_types = 1);

use Flute\Admin\Packages\User\Controllers\UserDataExportController;

// Old bookmarks land on the site accounts view.
router()->any('/admin/users', static fn() => response()->redirect((string) url(
    '/admin/players?players-table_filters%5Bsegment%5D=site',
)))->middleware(['can:admin']);

router()
    ->get('admin/users/data-export', [UserDataExportController::class, 'download'])
    ->middleware(['can:admin.users'])
    ->name('admin.users.data-export');
