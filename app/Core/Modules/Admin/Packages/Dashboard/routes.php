<?php

declare(strict_types = 1);

use Flute\Admin\Packages\Dashboard\Pages\AnalyticsPage;
use Flute\Admin\UI\Home\Pages\HomePage;
use Flute\Core\Router\Router;

Router::page('/admin', HomePage::class);
Router::page('/admin/analytics', AnalyticsPage::class)->name('admin.analytics');

// The old dashboard URL redirects so bookmarks and deep links don't 404.
router()->redirect('/admin/dashboard', '/admin');
