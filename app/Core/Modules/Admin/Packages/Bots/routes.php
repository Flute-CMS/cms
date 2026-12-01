<?php

declare(strict_types = 1);

use Flute\Admin\Packages\Bots\Pages\BotCommandsPage;
use Flute\Core\Router\Router;

Router::page('/admin/bots', BotCommandsPage::class);
