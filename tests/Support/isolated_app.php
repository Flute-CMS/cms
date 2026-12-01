<?php

declare(strict_types = 1);

/**
 * Global app() and url() for a test that runs in its own process (RunTestsInSeparateProcesses): app() hands out only
 * the services the test put into $GLOBALS['__isolated_services'], url() returns the path as given.
 */

if (!function_exists('app')) {
    function app(?string $id = null): object
    {
        return $GLOBALS['__isolated_services'][$id] ?? throw new RuntimeException(
            "No such service in this test: {$id}",
        );
    }
}

if (!function_exists('url')) {
    function url(?string $path = null): string
    {
        return (string) $path;
    }
}
