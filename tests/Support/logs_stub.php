<?php

/**
 * `logs()` for unit tests of code that only reports through it: a logger that keeps nothing.
 * Harmless when the real helper is already loaded (same guard as translator_stub.php).
 */

declare(strict_types = 1);

if (!function_exists('logs')) {
    function logs(string $name = 'flute'): Psr\Log\LoggerInterface
    {
        return new Psr\Log\NullLogger();
    }
}
