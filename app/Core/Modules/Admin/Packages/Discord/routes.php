<?php

declare(strict_types = 1);

use Flute\Admin\Packages\Discord\Pages\DiscordSetupPage;
use Flute\Core\Router\Router;

Router::page('/admin/discord', DiscordSetupPage::class);
