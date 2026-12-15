<?php

declare(strict_types = 1);

namespace Flute\Core\Optimize;

final class ConfigCompiler
{
    /** Configs that read the environment: never frozen into the compiled file, read from disk by every process. */
    public const INFRASTRUCTURE = ['cache', 'database'];

    public function __construct(
        private readonly string $basePath,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function compile(): array
    {
        $baseConfigPath = $this->basePath . 'config';
        $overlayPath = $this->basePath . 'config-dev';

        $merged = $this->scanConfigDirectory($baseConfigPath);
        $baseDebug = filter_var($merged['app']['debug'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if (is_dir($overlayPath)) {
            $merged = self::deepMerge($merged, $this->scanConfigDirectory($overlayPath));
        }

        // The compiled file serves only non-dev environments (shouldUseCompiledConfig), so a leftover
        // dev overlay must not switch them on there: debug follows config/app.php, where the admin saves it.
        $merged['app'] = [...( $merged['app'] ?? [] ), 'debug' => $baseDebug, 'development_mode' => false];

        $export = var_export(array_diff_key($merged, array_flip(self::INFRASTRUCTURE)), true);
        $output =
            rtrim($this->basePath, DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR
            . 'storage'
            . DIRECTORY_SEPARATOR
            . 'app'
            . DIRECTORY_SEPARATOR
            . 'compiled'
            . DIRECTORY_SEPARATOR
            . 'config.php';
        CompiledPaths::writeAtomic($output, "<?php\n\ndeclare(strict_types = 1);\n\nreturn {$export};\n");

        return $merged;
    }

    /**
     * @return array<string, mixed>
     */
    public static function loadMergedFromDisk(string $basePath): array
    {
        $compiler = new self($basePath);
        $baseConfigPath = $basePath . 'config';
        $overlayPath = $basePath . 'config-dev';

        $merged = $compiler->scanConfigDirectory($baseConfigPath);

        if (is_dir($overlayPath)) {
            $merged = self::deepMerge($merged, $compiler->scanConfigDirectory($overlayPath));
        }

        return $merged;
    }

    /**
     * @return array<string, mixed>
     */
    public static function loadInfrastructure(string $basePath): array
    {
        $configs = [];

        foreach (self::INFRASTRUCTURE as $name) {
            foreach ([$basePath . 'config', $basePath . 'config-dev'] as $directory) {
                $path = $directory . DIRECTORY_SEPARATOR . $name . '.php';
                if (!is_file($path)) {
                    continue;
                }

                try {
                    $config = require $path;
                } catch (\Throwable $e) {
                    @error_log("Flute: skipping invalid config file {$path}: {$e->getMessage()}");

                    continue;
                }

                if (is_array($config)) {
                    $configs[$name] = isset($configs[$name]) ? self::deepMerge($configs[$name], $config) : $config;
                }
            }
        }

        return $configs;
    }

    /**
     * @return array<string, mixed>
     */
    private function scanConfigDirectory(string $directory): array
    {
        if (!is_dir($directory)) {
            return [];
        }

        $configs = [];

        // Read on every request until `php flute optimize` has run: a plain glob, not a Finder.
        foreach (glob($directory . DIRECTORY_SEPARATOR . '*.php') ?: [] as $path) {
            $configName = basename($path, '.php');

            try {
                $config = require $path;
            } catch (\Throwable $e) {
                // Skip a broken file (e.g. a syntax error after a manual edit); error_log, as the logger may not be booted.
                @error_log("Flute: skipping invalid config file {$path}: {$e->getMessage()}");

                continue;
            }

            if (!is_array($config)) {
                continue;
            }

            $configs[$configName] = $config;
        }

        return $configs;
    }

    /**
     * An overlay map with `'__whole' => true` replaces the base map instead of merging: the only way to drop a base key.
     */
    public const WHOLE = '__whole';

    /**
     * @param array<string, mixed> $base
     * @param array<string, mixed> $overlay
     *
     * @return array<string, mixed>
     */
    public static function deepMerge(array $base, array $overlay): array
    {
        foreach ($overlay as $key => $value) {
            if (is_array($value) && array_key_exists(self::WHOLE, $value)) {
                unset($value[self::WHOLE]);
                $base[$key] = $value;

                continue;
            }

            // An empty array laid over a map empties it: merging would bring the base back.
            if (
                isset($base[$key])
                && is_array($base[$key])
                && is_array($value)
                && $value !== []
                && self::isAssoc($base[$key])
                && self::isAssoc($value)
            ) {
                $base[$key] = self::deepMerge($base[$key], $value);
                continue;
            }

            $base[$key] = $value;
        }

        return $base;
    }

    /**
     * @param array<mixed> $array
     */
    private static function isAssoc(array $array): bool
    {
        if ($array === []) {
            return true;
        }

        return array_keys($array) !== range(0, count($array) - 1);
    }
}
