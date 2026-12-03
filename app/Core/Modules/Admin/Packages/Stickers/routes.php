<?php

declare(strict_types = 1);

use Flute\Admin\Packages\Stickers\Pages\StickerPacksPage;
use Flute\Core\Router\Router;

Router::page('/admin/stickers', StickerPacksPage::class);
