<?php

declare(strict_types = 1);

use Flute\Admin\Packages\Currency\Pages\CurrencyListPage;
use Flute\Core\Router\Router;

Router::page('/admin/currency', CurrencyListPage::class);
