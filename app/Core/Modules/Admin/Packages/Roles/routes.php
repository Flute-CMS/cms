<?php

declare(strict_types = 1);

use Flute\Admin\Packages\Roles\Pages\RoleEditorPage;
use Flute\Core\Router\Router;

Router::page('/admin/roles', RoleEditorPage::class);
