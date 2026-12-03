<?php

declare(strict_types = 1);

namespace Flute\Core\Services\Concerns\ConfigurationService;

use Flute\Core\Optimize\CompiledPaths;
use Flute\Core\Optimize\ConfigCompiler;
use Flute\Core\Support\ProjectPath;
use RuntimeException;
use Throwable;

/** Where a saved config file goes and how it is written without leaving a half-written file behind. */
trait WritesConfigFiles
{
    /**
     * Where saved settings go instead of config/: `CONFIG_WRITE_DIRECTORY`, and under a
     * test run always a directory of its own — a test never rewrites the repository's
     * config/. What is saved there is read back over config/ and config-dev/.
     */
    public function writeDirectory(): ?string
    {
        $basePath = self::basePath();
        if ($this->configsPath !== $basePath . 'config') {
            return null;
        }

        $directory = (string) getenv('CONFIG_WRITE_DIRECTORY');
        if ($directory === '' && ( getenv('FLUTE_TESTING') === '1' || ( $_ENV['FLUTE_TESTING'] ?? null ) === '1' )) {
            $directory = 'storage/app/config-test';
        }
        if ($directory === '') {
            return null;
        }

        return ProjectPath::resolve($directory, $basePath);
    }

    private function configFilePath(string $configName): string
    {
        $own = $this->writeDirectory();
        if ($own !== null) {
            return $own . DIRECTORY_SEPARATOR . $configName . '.php';
        }

        $filePath = $this->configsPath . DIRECTORY_SEPARATOR . $configName . '.php';

        // The runtime tree is base config deep-merged with config-dev/ — when an
        // overlay file exists for this name, the merged array must land THERE:
        // writing it into config/ would bake dev-only values (local URL, debug
        // keys) into the base file that ships to production. The overlay fully
        // shadows the base at load time, so saved values still take effect.
        $basePath = self::basePath();
        if ($this->configsPath === $basePath . 'config') {
            $overlayFile = $basePath . 'config-dev' . DIRECTORY_SEPARATOR . $configName . '.php';
            if (is_file($overlayFile)) {
                $filePath = $overlayFile;
            }
        }

        return $filePath;
    }

    /**
     * A save must not leave production reading every config file per request:
     * rebuild the compiled config when one exists, drop it only if that fails.
     */
    private function refreshCompiledCache(): void
    {
        if (!is_file(CompiledPaths::config()) || $this->writeDirectory() !== null) {
            return;
        }

        $basePath = self::basePath();
        if ($this->configsPath === $basePath . 'config') {
            try {
                ( new ConfigCompiler($basePath) )->compile();

                return;
            } catch (Throwable $e) {
                $this->reportConfigSaveSkip('compiled', 'recompile failed, dropping it: ' . $e->getMessage());
            }
        }

        $this->invalidateCompiledCache();
    }

    public function invalidateCompiledCache(): void
    {
        $compiled = CompiledPaths::config();
        if (is_file($compiled)) {
            @unlink($compiled);
        }
    }

    private function isPlainData(mixed $value): bool
    {
        if (is_array($value)) {
            foreach ($value as $item) {
                if (!$this->isPlainData($item)) {
                    return false;
                }
            }

            return true;
        }

        return $value === null || is_scalar($value);
    }

    private function reportConfigSaveSkip(string $configName, string $reason): void
    {
        if (function_exists('logs')) {
            try {
                logs()->warning("Config save skipped for '{$configName}': {$reason}");
            } catch (Throwable) {
                // @mago-expect lint:no-empty-catch-clause — the logger itself failed: nowhere left to report.
            }
        }
    }

    private function writeConfigFile(string $filePath, string $content): void
    {
        $this->ensureConfigPathWritable($filePath);
        // The rename drops the old mode; keep what the owner set, else readable by the web server but writable by nobody else.
        $mode = is_file($filePath) ? @fileperms($filePath) & 0o777 : 0o644;

        try {
            CompiledPaths::writeAtomic($filePath, $content);
            if (PHP_OS_FAMILY !== 'Windows') {
                @chmod($filePath, $mode & ~0o002);
            }

            return;
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — falls through to the in-place write below
        }

        // Last resort when the directory is not writable but the file is (e.g. a
        // bind-mounted config/): non-atomic, but saves are serialised by the lock.
        if (@file_put_contents($filePath, $content, LOCK_EX) !== false) {
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($filePath, true);
            }

            return;
        }

        throw new RuntimeException("Failed to write configuration to {$filePath}");
    }

    private function ensureConfigPathWritable(string $filePath): void
    {
        // Config files hold secrets: never widen access for other system users to get a write through.
        $dir = dirname($filePath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0o770, true);
        }
    }
}
