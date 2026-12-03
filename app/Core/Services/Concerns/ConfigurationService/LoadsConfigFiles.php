<?php

declare(strict_types = 1);

namespace Flute\Core\Services\Concerns\ConfigurationService;

use Flute\Core\Optimize\CompiledPaths;
use Flute\Core\Optimize\ConfigCompiler;
use Flute\Core\Runtime\WorkerRuntime;
use Symfony\Component\Finder\Finder;
use Throwable;

/** Reading the configuration from disk: the compiled file, the config directories and saved settings. */
trait LoadsConfigFiles
{
    protected function getConfigFiles(): array
    {
        $compiled = CompiledPaths::config();
        if ($this->shouldUseCompiledConfig($compiled)) {
            try {
                /** @var mixed $configs */
                $configs = require $compiled;
            } catch (Throwable $e) {
                $this->reportConfigLoadFailure($compiled, $e->getMessage());
                $configs = null;
            }

            if (is_array($configs)) {
                return [...$configs, ...ConfigCompiler::loadInfrastructure(self::basePath())];
            }

            // Corrupt/truncated compiled artifact (e.g. short write on a full
            // disk): drop it so the next optimize recompiles, and fall through
            // to loading the source configs below instead of 500ing the site.
            @unlink($compiled);
        }

        $basePath = self::basePath();
        $defaultConfigPath = $basePath . 'config';

        if ($this->configsPath !== $defaultConfigPath) {
            return $this->scanConfigFiles();
        }

        $merged = ConfigCompiler::loadMergedFromDisk($basePath);

        // A saved file holds the whole config of its name (a module's: what differs from its defaults).
        $own = $this->writeDirectory();
        foreach ($own === null ? [] : ( glob($own . DIRECTORY_SEPARATOR . '*.php') ?: [] ) as $file) {
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($file, true);
            }
            try {
                $saved = require $file;
            } catch (Throwable $e) {
                $this->reportConfigLoadFailure($file, $e->getMessage());

                continue;
            }
            if (is_array($saved)) {
                $merged[basename($file, '.php')] = $saved;
            }
        }

        return $merged;
    }

    /**
     * A worker reads the config once, at its boot, from the server's opcache, which production runs without timestamp
     * checks: a file the console rewrote would come back as it was before. The first worker to boot on a generation
     * this opcache has not seen drops the config code and caches a marker; a marker another server process wrote is not
     * in this opcache and proves nothing.
     * Dropped entries stay as wasted opcache memory, so this happens once per saved generation, not per boot.
     */
    private function forgetCompiledCode(): void
    {
        if (!defined('FLUTE_WORKER') || !\FLUTE_WORKER || !function_exists('opcache_invalidate')) {
            return;
        }

        $generationFile = WorkerRuntime::generationFile(self::basePath());
        $generation = (string) @file_get_contents($generationFile);
        $marker = $generationFile . '-opcache.php';
        if (opcache_is_script_cached($marker) && ( @include $marker ) === $generation) {
            return;
        }

        $base = self::basePath();
        $directories = [CompiledPaths::root(), $base . 'config', $base . 'config-dev', $this->configsPath];
        $own = $this->writeDirectory();
        if ($own !== null) {
            $directories[] = $own;
        }

        foreach (array_unique($directories) as $directory) {
            foreach (glob($directory . DIRECTORY_SEPARATOR . '*.php') ?: [] as $file) {
                @opcache_invalidate($file, true);
            }
        }

        try {
            CompiledPaths::writeAtomic($marker, '<?php return ' . var_export($generation, true) . ";\n");
            @opcache_compile_file($marker);
        } catch (Throwable $e) {
            $this->reportConfigLoadFailure($marker, $e->getMessage());
        }
    }

    private function shouldUseCompiledConfig(string $compiledPath): bool
    {
        if (!is_file($compiledPath)) {
            return false;
        }

        if (getenv('FLUTE_TESTING') === '1' || ( $_ENV['FLUTE_TESTING'] ?? null ) === '1') {
            return false;
        }

        $env = strtolower((string) ( getenv('APP_ENV') ?: $_ENV['APP_ENV'] ?? 'production' ));

        return !in_array($env, ['development', 'dev', 'local', 'test'], true);
    }

    protected function scanConfigFiles(): array
    {
        if (!is_dir($this->configsPath)) {
            return [];
        }

        $finder = new Finder();
        $finder->files()->in($this->configsPath)->name('*.php');

        $configFiles = [];
        foreach ($finder as $file) {
            $configName = $file->getBasename('.php');
            try {
                $config = require $file->getRealPath();
            } catch (Throwable $e) {
                $this->reportConfigLoadFailure($file->getRealPath(), $e->getMessage());

                continue;
            }

            if (!is_array($config)) {
                $this->reportConfigLoadFailure($file->getRealPath(), 'configuration file must return an array');

                continue;
            }

            $configFiles[$configName] = $config;
        }

        return $configFiles;
    }

    private function reportConfigLoadFailure(string $path, string $reason): void
    {
        if (function_exists('logs')) {
            try {
                logs()->warning("Skipping invalid config file {$path}: {$reason}");
            } catch (Throwable) {
                // @mago-expect lint:no-empty-catch-clause — the logger itself failed: nowhere left to report.
            }
        }
    }
}
