<?php

declare(strict_types = 1);

use Flute\Core\Router\Router;

Router::page('/admin/fixture', 'FixturePage');
Router::getInstance()->get('/admin/fixture-legacy', 'x');
