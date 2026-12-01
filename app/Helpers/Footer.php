<?php

use Flute\Core\Services\FooterService;

if (!function_exists('footer')) {
    function footer(): FooterService
    {
        return app(FooterService::class);
    }
}
