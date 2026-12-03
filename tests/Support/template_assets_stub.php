<?php

/**
 * Container-free helpers for unit tests of TemplateAssets and AssetBundler, shadowing the real ones in their namespaces.
 * Every such test requires this one file: whichever file loads first defines the shims for the whole process.
 *
 * $GLOBALS['__flute_template_tmp'], when set, moves storage_path() to `<tmp>/storage/`; with
 * `new TemplateAssets('<tmp>/public/')` a test then writes nothing under the real public/ or storage/.
 */

declare(strict_types = 1);

namespace {
    $GLOBALS['__flute_bundle_enabled'] ??= false;
    // 0 = the production chunk cap.
    $GLOBALS['__flute_bundle_chunk_max_bytes'] ??= 0;
    $GLOBALS['__flute_template_tmp'] ??= null;
    $GLOBALS['__flute_template_log'] ??= [];
}

namespace Flute\Tests\Support\TemplateAssetsStub {
    /** Keeps the errors in $GLOBALS['__flute_template_log'], for a test that asserts one. */
    function recording_logger(): object
    {
        return new class {
            public function error(mixed $message): void
            {
                $GLOBALS['__flute_template_log'][] = (string) $message;
            }

            public function warning(mixed $message): void
            {
            }
        };
    }
}

namespace Flute\Core\Template {
    use Flute\Tests\Support\TemplateAssetsStub;

    if (!function_exists(__NAMESPACE__ . '\\config')) {
        function config(?string $key = null, mixed $default = null): mixed
        {
            return match ($key) {
                'assets.bundle' => (bool) $GLOBALS['__flute_bundle_enabled'],
                // Deterministic output: no vendored minifier or autoprefixer.
                'assets.minify', 'assets.autoprefix', 'app.convert_to_webp' => false,
                'assets.remote_asset_timeout', 'assets.remote_asset_max_bytes', 'assets.autoprefix_max_bytes' => 0,
                'assets.bundle_chunk_max_bytes' => (int) $GLOBALS['__flute_bundle_chunk_max_bytes'],
                'app.url' => 'http://localhost',
                default => $default,
            };
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\is_development')) {
        function is_development(): bool
        {
            return false;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\path')) {
        function path(string $path = ''): string
        {
            return BASE_PATH . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim($path, '/\\'));
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\url')) {
        function url(string $path = ''): string
        {
            return '/' . ltrim($path, '/');
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\logs')) {
        function logs(mixed $channel = null): object
        {
            return TemplateAssetsStub\recording_logger();
        }
    }
}

namespace Flute\Core\Template\Concerns {
    use Flute\Tests\Support\TemplateAssetsStub;

    if (!function_exists(__NAMESPACE__ . '\\app')) {
        function app(mixed $id = null): mixed
        {
            // Every caller wraps it in try/catch, so throwing keeps the test container-free.
            throw new \RuntimeException('container is not available in this unit test');
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\logs')) {
        function logs(mixed $channel = null): object
        {
            return TemplateAssetsStub\recording_logger();
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\url')) {
        function url(string $path = ''): string
        {
            return '/' . ltrim($path, '/');
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\config')) {
        function config(?string $key = null, mixed $default = null): mixed
        {
            return match ($key) {
                'app.url' => 'http://localhost',
                'app.convert_to_webp' => false,
                default => $default,
            };
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\storage_path')) {
        function storage_path(string $path = ''): string
        {
            $tmp = $GLOBALS['__flute_template_tmp'] ?? null;

            return ( is_string($tmp) ? $tmp . '/storage/' : BASE_PATH . 'storage/' ) . ltrim($path, '/');
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\path')) {
        function path(string $path = ''): string
        {
            return BASE_PATH . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim($path, '/\\'));
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\is_debug')) {
        function is_debug(): bool
        {
            return false;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\is_development')) {
        function is_development(): bool
        {
            return false;
        }
    }
}
