<?php

/**
 * `config()` for unit tests of Flute\Core\Localization: reads $GLOBALS['__lt_config'], and config()->set() writes it.
 * Every such test requires this one file, so the load order of test files cannot pick a weaker stand-in.
 */

declare(strict_types = 1);

namespace Flute\Core\Localization;

$GLOBALS['__lt_config'] ??= [];
$GLOBALS['__lt_lang'] ??= 'en';

if (!function_exists(__NAMESPACE__ . '\\config')) {
    function config(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return new class {
                public function set(string $key, mixed $value): void
                {
                    $GLOBALS['__lt_config'][$key] = $value;
                }
            };
        }

        return $GLOBALS['__lt_config'][$key] ?? $default;
    }
}
