<?php

declare(strict_types = 1);

use Flute\Admin\Packages\Assistant\AssistantPackage;
use Flute\Admin\Packages\Assistant\Pages\AssistantPage;
use Flute\Core\Router\Router;

Router::page(AssistantPackage::PATH, AssistantPage::class);
