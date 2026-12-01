<?php

declare(strict_types = 1);

namespace Flute\Tests\Support;

use PHPUnit\Framework\TestCase;

abstract class FluteTestCase extends TestCase
{
    protected static function projectPath(string $path = ''): string
    {
        $root = dirname(__DIR__, 2);

        return $path === ''
            ? $root
            : $root . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path);
    }

    /**
     * Clears the env vars for one load of the config file (re-evaluated via require, not require_once), then restores them.
     *
     * @return mixed The value the config file returns.
     */
    protected static function loadConfigWithoutEnv(string $relativePath, string ...$ignoreEnvVars): mixed
    {
        $saved = [];
        foreach ($ignoreEnvVars as $var) {
            $saved[$var] = getenv($var);
            putenv($var);
            unset($_ENV[$var], $_SERVER[$var]);
        }

        try {
            return require self::projectPath($relativePath);
        } finally {
            foreach ($saved as $var => $value) {
                if ($value !== false) {
                    putenv($var . '=' . $value);
                    $_ENV[$var] = $value;
                    $_SERVER[$var] = $value;
                }
            }
        }
    }
}
