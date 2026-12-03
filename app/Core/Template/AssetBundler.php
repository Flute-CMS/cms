<?php

declare(strict_types = 1);

namespace Flute\Core\Template;

use MatthiasMullie\Minify;
use Throwable;

/** Only local same-origin files are passed in. */
final class AssetBundler
{
    private const CSS_BUNDLE_DIR = 'assets/css/bundle/';

    private const JS_BUNDLE_DIR = 'assets/js/bundle/';

    private bool $minify;

    private string $publicPath;

    /**
     * @param bool        $minify     reuse the same minify gate as the per-asset path
     * @param string|null $publicPath absolute path to the public/ dir (defaults to BASE_PATH . 'public/')
     */
    public function __construct(bool $minify = true, ?string $publicPath = null)
    {
        $this->minify = $minify;
        $this->publicPath = rtrim($publicPath ?? \BASE_PATH . 'public', '/\\') . '/';
    }

    /**
     * @param array<int, string> $files absolute paths, in render order
     * @return string|null public-relative path (e.g. "assets/css/bundle/<hash>.css") or null when no
     *                     usable input exists
     */
    public function bundleCss(array $files): ?string
    {
        return $this->bundle($files, 'css', self::CSS_BUNDLE_DIR);
    }

    /**
     * @param array<int, string> $files absolute paths, in render order
     * @return string|null public-relative path (e.g. "assets/js/bundle/<hash>.js") or null when no
     *                     usable input exists
     */
    public function bundleJs(array $files): ?string
    {
        return $this->bundle($files, 'js', self::JS_BUNDLE_DIR);
    }

    /**
     * @param array<int, string> $files
     * @param 'css'|'js'          $type
     */
    private function bundle(array $files, string $type, string $bundleDir): ?string
    {
        $existing = $this->filterExisting($files);
        if ($existing === []) {
            return null;
        }

        $hash = $this->computeHash($existing, $type);
        $relativePath = $bundleDir . $hash . '.' . $type;
        $fullPath = $this->publicPath . $relativePath;

        if (is_file($fullPath)) {
            return $relativePath;
        }

        $content = $this->concatenate($existing, $type);
        if ($content === '') {
            return null;
        }

        $content = $this->minifyContent($content, $type);

        if (!$this->atomicWrite($fullPath, $content)) {
            return null;
        }

        return $relativePath;
    }

    /**
     * @param array<int, string> $files
     * @return array<int, string> existing readable absolute paths, order preserved
     */
    private function filterExisting(array $files): array
    {
        $out = [];

        foreach ($files as $file) {
            if (is_string($file) && $file !== '' && is_file($file)) {
                $out[] = $file;
            }
        }

        return $out;
    }

    /**
     * Order matters, so the list is never sorted.
     *
     * @param array<int, string> $files
     */
    private function computeHash(array $files, string $type): string
    {
        $parts = ['bundle-v2', $type, $this->minify ? '1' : '0'];

        foreach ($files as $file) {
            $parts[] = $this->identity($file) . ':' . ( @filemtime($file) ?: 0 );
        }

        return sha1(implode('|', $parts));
    }

    /**
     * Path identity relative to BASE_PATH (portable across deploy roots), mirroring
     * AssetCaching::assetCacheIdentity().
     */
    private function identity(string $path): string
    {
        $normalized = str_replace('\\', '/', $path);
        $basePath = rtrim(str_replace('\\', '/', \BASE_PATH), '/') . '/';

        if (str_starts_with($normalized, $basePath)) {
            return substr($normalized, strlen($basePath));
        }

        return $normalized;
    }

    /**
     * @param array<int, string> $files
     */
    private function concatenate(array $files, string $type): string
    {
        $chunks = [];

        foreach ($files as $file) {
            $raw = @file_get_contents($file);
            if ($raw === false) {
                logs()->warning("AssetBundler: unable to read {$file}");

                continue;
            }

            // A trailing semicolon/newline between JS files avoids ASI hazards when concatenating
            // files whose last statement lacks a terminator; a newline keeps CSS rule boundaries
            // intact pre-minify.
            $chunks[] = $type === 'js' ? rtrim($raw) . ";\n" : $this->rebaseUrls($raw, $file) . "\n";
        }

        return implode('', $chunks);
    }

    /**
     * A relative `url()` in a stylesheet under public/ is pointed from the bundle's folder to the same file,
     * so a font or image the source named beside itself still loads (and matches its preload).
     */
    private function rebaseUrls(string $css, string $file): string
    {
        $source = str_replace('\\', '/', dirname($file)) . '/';
        $public = str_replace('\\', '/', $this->publicPath);
        if (!str_starts_with($source, $public)) {
            return $css;
        }

        $up = str_repeat('../', substr_count(rtrim(self::CSS_BUNDLE_DIR, '/'), '/') + 1);
        $prefix = $up . substr($source, strlen($public));

        return (string) preg_replace_callback(
            '~url\(\s*([\'"]?)(?![a-z][a-z0-9+.-]*:|/|#)([^\'")]+)\1\s*\)~i',
            static fn(array $m): string => 'url(' . $m[1] . $prefix . $m[2] . $m[1] . ')',
            $css,
        );
    }

    private function minifyContent(string $content, string $type): string
    {
        if (!$this->minify) {
            return $content;
        }

        try {
            $minifier = $type === 'js' ? new Minify\JS() : new Minify\CSS();
            $minifier->add($content);

            return $minifier->minify();
        } catch (Throwable $e) {
            logs()->warning('AssetBundler: minify failed, serving concatenated content: ' . $e->getMessage());

            return $content;
        }
    }

    /** Temp file + rename: a concurrent reader never sees a half-written bundle. */
    private function atomicWrite(string $fullPath, string $content): bool
    {
        $dir = dirname($fullPath);
        if (!is_dir($dir) && !@mkdir($dir, 0o755, true) && !is_dir($dir)) {
            logs()->error("AssetBundler: cannot create bundle dir {$dir}");

            return false;
        }

        $tmp = $fullPath . '.' . getmypid() . '.' . bin2hex(random_bytes(4)) . '.tmp';

        if (@file_put_contents($tmp, $content, LOCK_EX) === false) {
            @unlink($tmp);
            logs()->error("AssetBundler: failed to write temp bundle {$tmp}");

            return false;
        }

        if (!@rename($tmp, $fullPath)) {
            @unlink($tmp);

            // A racing writer may have already produced the final file — treat that as success.
            return is_file($fullPath);
        }

        Precompressed::write($fullPath, $content);

        return true;
    }
}
