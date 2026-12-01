<?php

declare(strict_types = 1);

use Flute\Admin\Packages\Server\Controllers\RankUploadController;
use Flute\Admin\Packages\Server\Controllers\ServerConsoleController;
use Flute\Admin\Packages\Server\Controllers\ServerPanelHintController;
use Flute\Admin\Packages\Server\Controllers\ServerScanController;
use Flute\Admin\Packages\Server\Controllers\ServerStatusController;
use Flute\Admin\Packages\Server\Controllers\ServerTabController;
use Flute\Admin\Packages\Server\Pages\GameMenuPage;
use Flute\Admin\Packages\Server\Pages\ServerAddPage;
use Flute\Admin\Packages\Server\Pages\ServerDatabasePage;
use Flute\Admin\Packages\Server\Pages\ServerDeliveriesPage;
use Flute\Admin\Packages\Server\Pages\ServerImportPage;
use Flute\Admin\Packages\Server\Pages\ServerListPage;
use Flute\Admin\Packages\Server\Pages\ServerPanelLinkPage;
use Flute\Admin\Packages\Server\Pages\ServerPanelsPage;
use Flute\Admin\Packages\Server\Pages\ServerViewPage;
use Flute\Core\Router\Router;

Router::page('/admin/servers', ServerListPage::class)->name('admin.servers.index');
Router::page('/admin/servers/panels', ServerPanelsPage::class);
Router::page('/admin/servers/import', ServerImportPage::class);
Router::page('/admin/servers/add', ServerAddPage::class);
Router::page('/admin/servers/database', ServerDatabasePage::class);
Router::page('/admin/servers/panel-link', ServerPanelLinkPage::class);
// Groups live on the servers list and plugin databases on each server's
// «Plugins» tab now; the old URLs redirect. Both must precede the /{id} catch-all.
router()->any('/admin/servers/groups', static fn() => response()->redirect((string) url(
    '/admin/servers',
)))->middleware(['can:admin.servers.view']);
router()->any('/admin/servers/integrations', static fn() => response()->redirect((string) url(
    '/admin/servers',
)))->middleware(['can:admin.servers.view']);
Router::page('/admin/servers/menu', GameMenuPage::class);
Router::page('/admin/servers/deliveries', ServerDeliveriesPage::class)->name('admin.servers.deliveries');

router()
    ->post('/admin/servers/upload-ranks', [RankUploadController::class, 'upload'])
    ->middleware(['can:admin.servers', 'csrf']);
router()
    ->post('/admin/servers/delete-ranks', [RankUploadController::class, 'delete'])
    ->middleware(['can:admin.servers', 'csrf']);
router()->get('/admin/servers/panel-hint', [ServerPanelHintController::class, 'show'])->middleware('can:admin.servers');
router()->get('/admin/servers/status', [ServerStatusController::class, 'status'])->middleware('can:admin.servers.view');
router()->get('/admin/servers/tab', [ServerTabController::class, 'show'])->middleware('can:admin.servers.view');
router()->get('/admin/servers/scan', [ServerScanController::class, 'scan'])->middleware('can:admin.servers');
router()->get('/admin/servers/game-preview', [ServerScanController::class, 'gamePreview'])->middleware(
    'can:admin.servers',
);
router()->get('/admin/servers/console-ws', [ServerConsoleController::class, 'websocket'])->middleware([
    'can:admin.servers',
    'elevated',
]);
router()->get('/admin/servers/console-log', [ServerConsoleController::class, 'log'])->middleware([
    'can:admin.servers',
    'elevated',
]);
router()
    ->post('/admin/servers/console-cmd', [ServerConsoleController::class, 'command'])
    ->middleware(['can:admin.servers', 'csrf', 'throttle:user,30,60', 'elevated']);

Router::page('/admin/servers/{id}', ServerViewPage::class);
