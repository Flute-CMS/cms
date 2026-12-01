<?php

declare(strict_types = 1);

use Flute\Admin\Packages\Social\Pages\SocialListPage;
use Flute\Core\Router\Router;

Router::page('/admin/socials', SocialListPage::class);
