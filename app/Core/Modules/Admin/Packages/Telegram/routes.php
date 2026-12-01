<?php

declare(strict_types = 1);

use Flute\Admin\Packages\Telegram\Pages\TelegramSetupPage;
use Flute\Core\Router\Router;

Router::page('/admin/telegram', TelegramSetupPage::class);
