<?php

declare(strict_types = 1);

use Flute\Admin\Packages\Inbox\Pages\InboxPage;
use Flute\Core\Router\Router;

Router::page('/admin/inbox', InboxPage::class);
