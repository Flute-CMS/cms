<?php

declare(strict_types = 1);

use Flute\Admin\Packages\Cosmetics\Pages\CosmeticPackListPage;
use Flute\Core\Router\Router;

Router::page('/admin/cosmetic-packs', CosmeticPackListPage::class);
