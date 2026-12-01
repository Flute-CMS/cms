<?php

declare(strict_types = 1);

namespace Flute\Core\Services;

use Exception;
use Flute\Core\Optimize\CompiledPaths;
use Flute\Core\Storage\Contracts\StorageDisk;
use Flute\Core\Storage\StorageManager;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;
use Throwable;

class FileSystemService extends Filesystem
{
    private const HELPERS_META_TRUST_SECONDS = 10;

    /**
     * Storage-abstraction accessor: null when the StorageManager is not registered, so callers keep their local path.
     */
    public function disk(?string $name = null): ?StorageDisk
    {
        try {
            if (!function_exists('app')) {
                return null;
            }

            $manager = app(StorageManager::class);
            if (!$manager instanceof StorageManager) {
                return null;
            }

            return $manager->disk($name);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Import helpers in the file system, using cache if available.
     */
    public function importHelpers(): void
    {
        $cacheDir = BASE_PATH . 'storage' . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'cache';
        $cacheFile = $cacheDir . DIRECTORY_SEPARATOR . 'helpers.cache.php';
        $metaFile = $cacheDir . DIRECTORY_SEPARATOR . 'helpers.cache.meta.php';
        $lockFile = $cacheDir . DIRECTORY_SEPARATOR . 'helpers.cache.lock';
        $helpersPath = BASE_PATH . 'app' . DIRECTORY_SEPARATOR . 'Helpers';

        if ($this->tryLoadCache($cacheFile, $metaFile, $helpersPath)) {
            return;
        }

        try {
            $this->mkdir($cacheDir);
        } catch (Throwable) {
            $this->loadHelpersDirectly($helpersPath);

            return;
        }

        // Use FileLockService for concurrent access protection
        $handle = FileLockService::acquireLockWithWait($lockFile, 2.0);

        if ($handle === false) {
            // Could not acquire lock, try to load cache anyway or generate without lock
            if ($this->tryLoadCache($cacheFile, $metaFile, $helpersPath)) {
                return;
            }

            try {
                $this->generateHelpersCache($helpersPath, $cacheFile);
                $this->writeHelpersCacheMeta($helpersPath, $metaFile);
            } catch (Throwable) {
                $this->loadHelpersDirectly($helpersPath);
            }

            return;
        }

        try {
            if ($this->tryLoadCache($cacheFile, $metaFile, $helpersPath)) {
                return;
            }

            $this->generateHelpersCache($helpersPath, $cacheFile);
            $this->writeHelpersCacheMeta($helpersPath, $metaFile);
        } catch (Throwable) {
            $this->loadHelpersDirectly($helpersPath);
        } finally {
            FileLockService::releaseLock($handle);
        }
    }

    /**
     * Update a PHP configuration file.
     *
     * @param string $filePath Full path to the configuration file
     * @param array $newConfig New configuration array to write to the file
     *
     * @throws Exception
     */
    public function updateConfig(string $filePath, array $newConfig): void
    {
        if (!is_writable($filePath)) {
            throw new Exception(sprintf('Configuration file "%s" is not writable.', $filePath));
        }

        $configString = "<?php\n\nreturn " . var_export($newConfig, true) . ';';
        $this->dumpFile($filePath, $configString);

        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($filePath, /* force */ true);
        }
    }

    /**
     * Generate helpers cache file from the specified directory.
     */
    private function generateHelpersCache(string $dir, string $cacheFile): void
    {
        $finder = new Finder();
        $finder->files()->ignoreDotFiles(true)->in($dir)->sortByName();

        $this->mkdir(dirname($cacheFile));

        $paths = [];
        foreach ($finder as $file) {
            $paths[] = $file->getPathname();
        }
        $cacheContent = self::compileHelpers($paths);

        CompiledPaths::writeAtomic($cacheFile, $cacheContent);
        require_once $cacheFile;
    }

    /**
     * Attempt to load helpers cache; rebuild trigger if it looks broken.
     */
    private function tryLoadCache(string $cacheFile, string $metaFile, string $helpersDir): bool
    {
        if (!$this->isCacheValid($cacheFile) || !$this->isHelpersMetaValid($metaFile, $helpersDir)) {
            return false;
        }

        try {
            require_once $cacheFile;
        } catch (Throwable $e) {
            @unlink($cacheFile);
            @unlink($metaFile);

            return false;
        }

        $required = ['is_cli', 'app', 'config'];

        $isHealthy = defined('FLUTE_HELPERS_OK');

        foreach ($required as $function) {
            if (!function_exists($function)) {
                $isHealthy = false;

                break;
            }
        }

        if ($isHealthy) {
            return true;
        }

        @unlink($cacheFile);
        @unlink($metaFile);

        return false;
    }

    /**
     * One file of every helper: comments and whitespace go, string literals stay byte for byte,
     * and the files' imports are hoisted to the top.
     *
     * @param list<string> $paths
     */
    public static function compileHelpers(array $paths): string
    {
        $imports = [];
        $bodies = [];
        foreach ($paths as $path) {
            [$body, $uses] = self::stripHelper($path);
            $bodies[] = $body;
            $imports = [...$imports, ...$uses];
        }

        return (
            "<?php if(!defined('FLUTE_HELPERS_OK')){define('FLUTE_HELPERS_OK','1');}"
            . implode('', array_unique($imports))
            . "\n\n"
            . implode("\n\n", $bodies)
            . "\n"
        );
    }

    /** @return array{string, list<string>} the code without its open tag and top-level imports, and those imports */
    private static function stripHelper(string $path): array
    {
        $code = '';
        $uses = [];
        $use = null;
        $depth = 0;
        $previous = null;
        $source = php_strip_whitespace($path);
        if ($source === '') {
            throw new RuntimeException('Cannot read helper ' . $path);
        }

        foreach (token_get_all($source) as $token) {
            [$id, $text] = is_array($token) ? [$token[0], $token[1]] : [null, $token];
            if ($id === T_OPEN_TAG) {
                continue;
            }
            if ($use !== null) {
                $use .= $text;
                if ($text === ';') {
                    $uses[] = trim($use);
                    $use = null;
                }

                continue;
            }
            if ($id === T_USE && $depth === 0 && in_array($previous, [null, ';', '}'], true)) {
                $use = $text;

                continue;
            }
            if ($text === '{' || $id === T_CURLY_OPEN || $id === T_DOLLAR_OPEN_CURLY_BRACES) {
                $depth++;
            } elseif ($text === '}') {
                $depth--;
            }
            if ($id !== T_WHITESPACE) {
                $previous = $text;
            }
            $code .= $text;
        }

        return [trim($code), $uses];
    }

    private function isCacheValid(string $cacheFile): bool
    {
        return file_exists($cacheFile) && is_readable($cacheFile);
    }

    private function isHelpersMetaValid(string $metaFile, string $helpersDir): bool
    {
        if (!is_file($metaFile) || !is_readable($metaFile)) {
            return false;
        }

        try {
            $meta = include $metaFile;
        } catch (Throwable) {
            return false;
        }

        if (!is_array($meta)) {
            return false;
        }

        $expectedFingerprint = $meta['fingerprint'] ?? null;
        if (!is_string($expectedFingerprint) || $expectedFingerprint === '') {
            return false;
        }

        // Production trusts the helpers meta longer: re-fingerprinting every few seconds is a load hotspot. Dev keeps the short window.
        // Keyed off APP_ENV: is_debug() is not loaded yet while helpers load.
        $trustWindow = getenv('APP_ENV') === 'development' ? self::HELPERS_META_TRUST_SECONDS : 600;

        $checkedAt = (int) ( $meta['checked_at'] ?? 0 );
        if ($checkedAt > 0 && ( time() - $checkedAt ) < $trustWindow) {
            return true;
        }

        try {
            $currentFingerprint = $this->computeHelpersFingerprint($helpersDir);
        } catch (Throwable) {
            return false;
        }

        $valid = hash_equals($expectedFingerprint, $currentFingerprint);

        if ($valid) {
            $this->writeHelpersCacheMeta($helpersDir, $metaFile, $expectedFingerprint);
        }

        return $valid;
    }

    private function writeHelpersCacheMeta(string $helpersDir, string $metaFile, ?string $fingerprint = null): void
    {
        if ($fingerprint === null) {
            try {
                $fingerprint = $this->computeHelpersFingerprint($helpersDir);
            } catch (Throwable) {
                return;
            }
        }

        $meta = [
            'fingerprint' => $fingerprint,
            'written_at' => time(),
            'checked_at' => time(),
        ];

        $this->mkdir(dirname($metaFile));
        try {
            CompiledPaths::writeAtomic($metaFile, '<?php return ' . var_export($meta, true) . ';');
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — meta is an optimisation; a missing one triggers a rebuild
        }
    }

    private function computeHelpersFingerprint(string $helpersDir): string
    {
        $finder = new Finder();
        $finder->files()->ignoreDotFiles(true)->in($helpersDir)->name('*.php')->sortByName();

        // The compiler itself is part of the input: a cache written by an older one is rebuilt.
        $parts = [__FILE__ . '|' . (int) @filemtime(__FILE__)];

        foreach ($finder as $file) {
            $real = $file->getRealPath() ?: $file->getPathname();
            $parts[] = $real . '|' . $file->getMTime() . '|' . $file->getSize();
        }

        return hash('sha256', implode("\n", $parts));
    }

    private function loadHelpersDirectly(string $helpersDir): void
    {
        $finder = new Finder();
        $finder->files()->ignoreDotFiles(true)->in($helpersDir)->name('*.php')->sortByName();

        foreach ($finder as $file) {
            require_once $file->getRealPath();
        }
    }
}
