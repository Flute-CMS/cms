<?php

declare(strict_types = 1);

use Flute\Admin\Packages\Redirects\Pages\RedirectListPage;
use Flute\Core\Router\Router;

Router::page('/admin/redirects', RedirectListPage::class);
