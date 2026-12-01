<?php

/**
 * Global is_debug() and logs() for a test process of its own: the module sorter reports cycles through them.
 */

declare(strict_types = 1);

if (!function_exists('is_debug')) {
    function is_debug(): bool
    {
        return (bool) ( $GLOBALS['topoSortDebug'] ?? false );
    }
}

if (!function_exists('logs')) {
    function logs(string $name = 'flute'): Psr\Log\LoggerInterface
    {
        return $GLOBALS['topoSortLogger'] ?? new Psr\Log\NullLogger();
    }
}
