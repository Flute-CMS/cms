<?php

declare(strict_types = 1);

use Flute\Core\Modules\GlobalSearch\Admin\Package\Pages\SearchSettingsPage;
use Flute\Core\Router\Router;

Router::page(SearchSettingsPage::URL, SearchSettingsPage::class);
