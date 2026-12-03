<?php

declare(strict_types = 1);

use Flute\Admin\Packages\Marketplace\Controllers\InstallStatusController;
use Flute\Admin\Packages\Marketplace\Pages\MarketplaceListPage;
use Flute\Admin\Packages\Marketplace\Pages\MarketplaceModulePage;
use Flute\Core\Router\Router;

Router::page('/admin/marketplace', MarketplaceListPage::class)->name('admin.marketplace');
// Before the {slug} page: polled while a module installs (runs a recorded install).
router()->get('/admin/marketplace/install-status', [InstallStatusController::class, 'status'])->middleware(
    'can:admin.boss',
);
Router::page('/admin/marketplace/{slug}', MarketplaceModulePage::class)->where('slug', '[A-Za-z0-9_.\-]{1,128}');
