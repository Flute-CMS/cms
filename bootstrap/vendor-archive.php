<?php

declare(strict_types = 1);

/**
 * Release-asset selection and zip extraction; vendor-free, see vendor-installer.php.
 */

if (!function_exists('flute_vendor_pick_asset')) {
    /**
     * Prefers the vendor-only archive; the full 'with-vendor' bundle is the fallback for old releases.
     * `digest` is the SHA-256 GitHub itself computed for the upload, null for assets older than that field.
     * @return array{name: string, url: string, size: int, digest: ?string}|null
     */
    function flute_vendor_pick_asset(array $assets): ?array
    {
        $preferred = null;
        $fallback = null;

        foreach ($assets as $asset) {
            if (!is_array($asset)) {
                continue;
            }

            $name = isset($asset['name']) ? (string) $asset['name'] : '';
            $url = isset($asset['browser_download_url']) ? (string) $asset['browser_download_url'] : '';

            if ($name === '' || $url === '' || !flute_vendor_url_allowed($url)) {
                continue;
            }

            $digest = preg_match('/^sha256:([a-f0-9]{64})$/i', (string) ( $asset['digest'] ?? '' ), $matches) === 1
                ? strtolower($matches[1])
                : null;
            $entry = ['name' => $name, 'url' => $url, 'size' => (int) ( $asset['size'] ?? 0 ), 'digest' => $digest];

            if (preg_match('/^vendor-.*\.zip$/i', $name) === 1) {
                $preferred = $entry;
            } elseif (preg_match('/with-vendor.*\.zip$/i', $name) === 1) {
                $fallback = $entry;
            }
        }

        return $preferred ?? $fallback;
    }

    function flute_vendor_asset_checksum(array $assets, string $assetName): ?string
    {
        foreach ($assets as $asset) {
            if (!is_array($asset) || ( $asset['name'] ?? '' ) !== $assetName . '.sha256') {
                continue;
            }

            $url = (string) ( $asset['browser_download_url'] ?? '' );
            if ($url === '') {
                return null;
            }

            $body = flute_vendor_http_body($url, 15);
            if (is_string($body) && preg_match('/\b([a-f0-9]{64})\b/i', $body, $matches) === 1) {
                return strtolower($matches[1]);
            }

            return null;
        }

        return null;
    }

    /**
     * The first package of composer.lock that the unpacked vendor lacks or holds in another version;
     * null when they agree or the site has no lock to compare with.
     */
    function flute_vendor_lock_mismatch(string $basePath, string $vendorDir): ?string
    {
        $lock = json_decode((string) @file_get_contents($basePath . 'composer.lock'), true);
        if (!is_array($lock) || !is_array($lock['packages'] ?? null)) {
            return null;
        }

        $installed = json_decode((string) @file_get_contents($vendorDir . '/composer/installed.json'), true);
        $versions = [];
        foreach (is_array($installed) ? (array) ( $installed['packages'] ?? [] ) : [] as $package) {
            if (is_array($package) && isset($package['name'], $package['version'])) {
                $versions[(string) $package['name']] = (string) $package['version'];
            }
        }

        foreach ($lock['packages'] as $package) {
            if (!is_array($package) || !isset($package['name'], $package['version'])) {
                continue;
            }

            if (( $versions[(string) $package['name']] ?? null ) !== (string) $package['version']) {
                return $package['name'] . ' ' . $package['version'];
            }
        }

        return null;
    }

    /**
     * Path prefix before vendor/ in the archive (empty for a vendor-only zip).
     */
    function flute_vendor_detect_prefix(ZipArchive $zip): ?string
    {
        if ($zip->locateName('vendor/autoload.php') !== false) {
            return '';
        }

        // Entries are in directory order, so vendor/ can sit past any fixed window: scan every name.
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (!is_string($name)) {
                continue;
            }

            $normalized = flute_vendor_normalize_entry($name);
            $position = strpos($normalized, 'vendor/');

            if ($position === 0) {
                return '';
            }

            if ($position !== false && substr($normalized, $position - 1, 1) === '/') {
                return substr($normalized, 0, $position);
            }
        }

        return null;
    }

    function flute_vendor_normalize_entry(string $name): string
    {
        $normalized = ltrim(str_replace('\\', '/', $name), '/');

        while (substr($normalized, 0, 2) === './') {
            $normalized = substr($normalized, 2);
        }

        return $normalized;
    }

    /**
     * vendor/... for entries worth extracting, null otherwise; traversal and null-byte names are dropped.
     */
    function flute_vendor_relative_entry(string $name, string $prefix): ?string
    {
        if (strpos($name, "\0") !== false) {
            return null;
        }

        $normalized = flute_vendor_normalize_entry($name);
        $expected = $prefix . 'vendor/';

        if (strncmp($normalized, $expected, strlen($expected)) !== 0) {
            return null;
        }

        $relative = substr($normalized, strlen($prefix));

        foreach (explode('/', $relative) as $segment) {
            if ($segment === '..') {
                return null;
            }
        }

        return $relative;
    }

    function flute_vendor_write_entry(ZipArchive $zip, string $name, string $targetPath): bool
    {
        if (substr($targetPath, -1) === '/') {
            return is_dir($targetPath) || @mkdir($targetPath, 0o755, true) || is_dir($targetPath);
        }

        $dir = dirname($targetPath);
        if (!is_dir($dir) && !@mkdir($dir, 0o755, true) && !is_dir($dir)) {
            return false;
        }

        $in = $zip->getStream($name);
        if (!is_resource($in)) {
            return false;
        }

        $out = @fopen($targetPath, 'wb');
        if (!is_resource($out)) {
            fclose($in);

            return false;
        }

        $copied = stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);

        if ($copied === false) {
            return false;
        }

        // Composer bin proxies run directly on some setups; getStream() drops the zip permission bits.
        if (strpos(str_replace('\\', '/', $targetPath), '/vendor/bin/') !== false) {
            @chmod($targetPath, 0o755);
        }

        return true;
    }

    /**
     * Time-budgeted recursive delete; false means the budget ran out, call again for the rest.
     */
    function flute_vendor_rrmdir(string $dir, float $deadline): bool
    {
        if (!is_dir($dir)) {
            return true;
        }

        $items = @scandir($dir);
        if (!is_array($items)) {
            return true;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            if (microtime(true) >= $deadline) {
                return false;
            }

            $path = $dir . DIRECTORY_SEPARATOR . $item;

            if (is_link($path)) {
                @unlink($path) || @rmdir($path);

                continue;
            }

            if (is_dir($path)) {
                if (!flute_vendor_rrmdir($path, $deadline)) {
                    return false;
                }

                continue;
            }

            @unlink($path);
        }

        return @rmdir($dir) || !is_dir($dir);
    }
}
