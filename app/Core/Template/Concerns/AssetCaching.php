<?php

declare(strict_types = 1);

namespace Flute\Core\Template\Concerns;

use Flute\Core\Template\Autoprefixer;
use MatthiasMullie\Minify;
use Symfony\Component\Filesystem\Filesystem;

trait AssetCaching
{
    public static function getAssetsCompileTime(): float
    {
        return self::$assetsCompileTime;
    }

    public function clearCache(): void
    {
        $this->assetPathCache = [];
        $this->compilationCache = [];
        $this->fallbackAssetPaths = [];
        $this->cachedThemeFallbackOrder = null;
    }

    public function clearStyleCache(): void
    {
        $cssCachePath = $this->publicRoot . 'assets/css/cache/*';
        $filesystem = new Filesystem();
        $filesystem->remove(glob($cssCachePath) ?: []);
        $this->clearCache();
    }

    protected function getCacheDir(string $type): string
    {
        return "assets/{$type}/cache/{$this->context()}/";
    }

    protected function getStaleCacheDir(string $type): string
    {
        return "assets/{$type}/cache_stale/{$this->context()}/";
    }

    protected function saveAsset(string $path, string $content): void
    {
        $content = $this->minifyContent($path, $content);
        $this->ensureDirectoryExists(dirname($path));
        // The web server sends the .br copy as is: the old one would outlive this write.
        @unlink($path . '.br');

        // Written beside and renamed in: the web server ignores flock, and a half-written sheet under an
        // immutable ?v= would stay in browsers.
        $tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (file_put_contents($tmp, $content) === false || !rename($tmp, $path)) {
            @unlink($tmp);
            logs()->error("Failed to write asset to path: {$path}");

            return;
        }

        \Flute\Core\Template\Precompressed::write($path, $content);
    }

    protected function copyAsset(string $sourcePath, string $destinationPath): void
    {
        $this->ensureDirectoryExists(dirname($destinationPath));

        // A brotli copy of what used to be here would be served instead of the new file.
        @unlink($destinationPath . '.br');

        if (!copy($sourcePath, $destinationPath)) {
            logs()->error("Failed to copy asset from {$sourcePath} to {$destinationPath}");
        }
    }

    protected function minifyContent(string $path, string $content): string
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        if ($extension === 'js' && $this->minifyAssets) {
            $minifier = new Minify\JS();
            $minifier->add($content);

            return $minifier->minify();
        }

        if ($extension === 'css' && $this->minifyAssets) {
            // In debug too: the pass costs a millisecond, and a dev that skips it does not see what production serves.
            if ($this->autoprefixAssets) {
                $content = Autoprefixer::prefix($content);
            }

            if ($content === '') {
                return '';
            }

            $minifier = new Minify\CSS();
            $minifier->add($content);

            return $minifier->minify();
        }

        return $content;
    }

    protected function ensureDirectoryExists(string $directory): void
    {
        // Two requests building assets at once both see no directory: the loser's mkdir fails with "File exists".
        if (!is_dir($directory) && !@mkdir($directory, 0o755, true) && !is_dir($directory)) {
            throw new \RuntimeException('Cannot create asset directory: ' . $directory);
        }
    }

    private function assetCacheIdentity(string $path): string
    {
        $normalized = str_replace('\\', '/', $path);
        $basePath = rtrim(str_replace('\\', '/', BASE_PATH), '/') . '/';

        if (str_starts_with($normalized, $basePath)) {
            return substr($normalized, strlen($basePath));
        }

        return $normalized;
    }

    private function withFileLock(string $lockFile, callable $callback): void
    {
        $handle = @fopen($lockFile, 'w+');
        if ($handle === false) {
            $callback();

            return;
        }

        if (flock($handle, LOCK_EX | LOCK_NB)) {
            try {
                $callback();
            } finally {
                flock($handle, LOCK_UN);
                fclose($handle);
                @unlink($lockFile);
            }

            return;
        }

        $waited = 0;
        while (!flock($handle, LOCK_SH | LOCK_NB)) {
            if ($waited >= 10) {
                fclose($handle);

                return;
            }
            usleep(100_000);
            $waited += 0.1;
        }
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}
