<?php

declare(strict_types = 1);

use Flute\Admin\Packages\Update\Pages\UpdateCenterPage;
use Flute\Admin\Packages\Update\Pages\UpdateNotesPage;
use Flute\Core\Router\Router;

Router::page('/admin/update', UpdateCenterPage::class);
Router::page('/admin/update/{id}', UpdateNotesPage::class)->where('id', '[A-Za-z0-9_.:\-]{1,128}');
