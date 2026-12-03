<?php

declare(strict_types = 1);

namespace Flute\Core\Services\CrashReporting;

use Flute\Core\App;

class CrashPaths
{
    public static function resolveBasePath(): string
    {
        if (defined('BASE_PATH')) {
            return (string) constant('BASE_PATH');
        }

        return dirname(__DIR__, 4);
    }

    public static function relativePath(string $path): string
    {
        if (!defined('BASE_PATH') || $path === '') {
            return $path;
        }

        $base = str_replace('\\', '/', rtrim((string) constant('BASE_PATH'), '\\/')) . '/';
        $path = str_replace('\\', '/', $path);

        if (str_starts_with($path, $base)) {
            return substr($path, strlen($base));
        }

        return $path;
    }

    public static function safeUrlPath(): string
    {
        return \Flute\Core\Support\ExceptionReporter::redactUri(
            (string) ( parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/' ),
        );
    }

    public static function getCmsVersion(): string
    {
        return App::VERSION;
    }
}
