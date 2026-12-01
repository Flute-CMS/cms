<?php

declare(strict_types = 1);

use Flute\Admin\Packages\ApiKey\Pages\ApiKeyListPage;
use Flute\Core\Router\Router;

Router::page('/admin/api-keys', ApiKeyListPage::class);
