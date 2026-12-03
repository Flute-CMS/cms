<?php

/**
 * `config()` for unit tests of Flute\Core\Services: what SessionServiceTestRuntime holds, else a fixed app key, else
 * the default. Every such test requires this one file, so the load order of test files cannot pick another stand-in.
 */

declare(strict_types = 1);

namespace Flute\Core\Services;

use Flute\Tests\Unit\Core\Services\Fixtures\SessionServiceTestRuntime;

if (!function_exists(__NAMESPACE__ . '\\config')) {
    function config(?string $key = null, mixed $default = null): mixed
    {
        return SessionServiceTestRuntime::config($key, $key === 'app.key' ? 'unit-test-secret' : $default);
    }
}
