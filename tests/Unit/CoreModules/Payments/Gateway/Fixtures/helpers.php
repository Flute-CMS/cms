<?php

declare(strict_types = 1);

/*
 * Namespace-local stand-ins for global helpers: one file, so every test sees the same definitions in any order.
 */

namespace Flute\Core\Modules\Payments\Gateway;

if (!function_exists(__NAMESPACE__ . '\\logs')) {
    function logs(): object
    {
        return new class() {
            public function __call(string $name, array $arguments): void
            {
            }
        };
    }

    function url(?string $path = null, array $params = []): object
    {
        return new class((string) $path, $params) {
            public function __construct(
                private string $path,
                private array $params,
            ) {
            }

            public function get(): string
            {
                return (
                    'https://site.test'
                    . $this->path
                    . ( $this->params === [] ? '' : '?' . http_build_query($this->params) )
                );
            }
        };
    }

    function __(string $key, array $replacements = []): string
    {
        return $key . ( $replacements === [] ? '' : ' ' . implode(',', $replacements) );
    }

    function app(): object
    {
        return new class() {
            public function getLang(): string
            {
                return 'ru';
            }
        };
    }

    function request(): object
    {
        return new class() {
            public function ip(): string
            {
                return '203.0.113.7';
            }
        };
    }
}

namespace Flute\Core\Modules\Payments\Gateway\Concerns;

if (!function_exists(__NAMESPACE__ . '\\logs')) {
    function logs(): object
    {
        return \Flute\Core\Modules\Payments\Gateway\logs();
    }
}

namespace Flute\Core\Modules\Payments\Gateway\Support;

if (!function_exists(__NAMESPACE__ . '\\storage_path')) {
    // A root bundle built in a test lands in the temp dir, not in the site's storage.
    function storage_path(string $path = ''): string
    {
        return sys_get_temp_dir() . '/flute-gateway-test/' . ltrim($path, '/');
    }
}
