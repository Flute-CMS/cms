<?php

use Flute\Core\Services\LoggerService;
use Monolog\Logger;

if (!function_exists('logs')) {
    function logs(string $name = 'flute'): Logger
    {
        /** @var LoggerService $logger */
        $logger = app(LoggerService::class);

        return $logger->getLogger($name);
    }
}
