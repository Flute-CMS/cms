<?php

use Flute\Core\Services\NavbarService;

if (!function_exists('navbar')) {
    function navbar(): NavbarService
    {
        return app(NavbarService::class);
    }
}
