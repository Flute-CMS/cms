<?php

declare(strict_types = 1);

/**
 * Install phases for the bootstrap installer. A phase returned unchanged means 'not finished, call again'.
 */

if (!function_exists('flute_vendor_run_phase')) {
    function flute_vendor_run_phase(string $basePath, array $state, float $deadline): array
    {
        switch ($state['phase']) {
            case 'resolve':
                return flute_vendor_phase_resolve($basePath, $state);
            case 'download':
                return flute_vendor_phase_download($basePath, $state, $deadline);
            case 'verify':
                return flute_vendor_phase_verify($basePath, $state);
            case 'extract':
                return flute_vendor_phase_extract($basePath, $state, $deadline);
            case 'swap':
                return flute_vendor_phase_swap($basePath, $state);
            case 'cleanup':
                return flute_vendor_phase_cleanup($basePath, $state, $deadline);
            default:
                return flute_vendor_fail($state, 'Unknown install phase: ' . (string) $state['phase']);
        }
    }

    function flute_vendor_local_version(string $basePath): string
    {
        $raw = @file_get_contents($basePath . 'public/meta.json');
        if (!is_string($raw) || $raw === '') {
            return '';
        }

        $decoded = json_decode($raw, true);
        $version = is_array($decoded) ? $decoded['version'] ?? '' : '';

        return is_string($version) ? trim($version) : '';
    }

    /**
     * The matching release wins so the archive matches composer.lock; latest is only the fallback.
     */
    function flute_vendor_phase_resolve(string $basePath, array $state): array
    {
        $repo = flute_vendor_repo();
        $api = 'https://api.github.com/repos/' . $repo['owner'] . '/' . $repo['name'] . '/releases/';

        $endpoints = [];
        $version = flute_vendor_local_version($basePath);
        if ($version !== '') {
            $endpoints[] = $api . 'tags/v' . rawurlencode($version);
        }
        $endpoints[] = $api . 'latest';

        $unverifiable = null;

        foreach ($endpoints as $endpoint) {
            $release = flute_vendor_http_json($endpoint);
            if (!is_array($release) || empty($release['assets']) || !is_array($release['assets'])) {
                continue;
            }

            $asset = flute_vendor_pick_asset($release['assets']);
            if ($asset === null) {
                continue;
            }

            // A .sha256 file published beside the archive, else the digest GitHub keeps for every upload.
            $checksum = flute_vendor_asset_checksum($release['assets'], $asset['name']) ?? $asset['digest'];
            if ($checksum === null) {
                $unverifiable = $asset['name'];

                continue;
            }

            $state['tag'] = isset($release['tag_name']) ? (string) $release['tag_name'] : null;
            $state['asset'] = $asset['name'];
            $state['url'] = $asset['url'];
            $state['size'] = $asset['size'];
            $state['sha256'] = $checksum;
            $state['phase'] = 'download';
            $state['message'] = 'Downloading ' . $asset['name'];

            return $state;
        }

        return flute_vendor_fail(
            $state,
            $unverifiable !== null
                ? 'The release publishes no checksum for ' . $unverifiable . ', so it was not downloaded.'
                : 'No release asset containing vendor was found for ' . $repo['owner'] . '/' . $repo['name'] . '.',
        );
    }

    function flute_vendor_phase_download(string $basePath, array $state, float $deadline): array
    {
        $target = flute_vendor_archive_path($basePath);
        $dir = dirname($target);
        if (!is_dir($dir) && !@mkdir($dir, 0o755, true) && !is_dir($dir)) {
            return flute_vendor_fail($state, 'Cannot create ' . $dir);
        }

        $have = is_file($target) ? (int) filesize($target) : 0;
        $total = (int) $state['size'];

        if ($total > 0 && $have >= $total) {
            $state['downloaded'] = $have;
            $state['phase'] = 'verify';

            return $state;
        }

        $result = flute_vendor_http_download((string) $state['url'], $target, $have, $deadline);
        $now = is_file($target) ? (int) filesize($target) : 0;

        if ($result['error'] !== null && $now <= $have) {
            return flute_vendor_fail($state, 'Download failed: ' . $result['error']);
        }

        // A slice may spend its whole budget on TLS and redirects; repeated no-progress slices must fail loudly.
        if ($now <= $have) {
            $state['stalled'] = (int) ( $state['stalled'] ?? 0 ) + 1;

            if ($state['stalled'] >= 6) {
                return flute_vendor_fail($state, 'The download stopped making progress.');
            }
        } else {
            $state['stalled'] = 0;
        }

        $state['downloaded'] = $now;

        if ($total > 0 && $now >= $total) {
            $state['phase'] = 'verify';
        } elseif ($total === 0 && $result['complete']) {
            $state['size'] = $now;
            $state['phase'] = 'verify';
        }

        return $state;
    }

    function flute_vendor_phase_verify(string $basePath, array $state): array
    {
        $target = flute_vendor_archive_path($basePath);
        $expected = $state['sha256'];

        if (!is_string($expected) || $expected === '') {
            @unlink($target);

            return flute_vendor_fail(
                $state,
                'There is no checksum to verify the download against, so it was discarded.',
            );
        }

        $actual = @hash_file('sha256', $target);
        if (!is_string($actual) || !hash_equals($expected, strtolower($actual))) {
            @unlink($target);

            return flute_vendor_fail($state, 'Checksum mismatch — the download was discarded.');
        }

        $state['phase'] = 'extract';
        $state['message'] = 'Extracting';

        return $state;
    }

    function flute_vendor_phase_extract(string $basePath, array $state, float $deadline): array
    {
        $zip = new ZipArchive();
        if ($zip->open(flute_vendor_archive_path($basePath)) !== true) {
            return flute_vendor_fail($state, 'The downloaded archive could not be opened.');
        }

        $root = flute_vendor_extract_root($basePath);
        if (!is_dir($root) && !@mkdir($root, 0o755, true) && !is_dir($root)) {
            $zip->close();

            return flute_vendor_fail($state, 'Cannot create ' . $root);
        }

        $state['extract_total'] = $zip->numFiles;

        if ($state['prefix'] === null) {
            $prefix = flute_vendor_detect_prefix($zip);
            if ($prefix === null) {
                $zip->close();

                return flute_vendor_fail($state, 'The archive does not contain a vendor directory.');
            }
            $state['prefix'] = $prefix;
        }

        $prefix = (string) $state['prefix'];
        $index = (int) $state['extract_index'];

        for (; $index < $zip->numFiles; $index++) {
            if (microtime(true) >= $deadline) {
                break;
            }

            $name = $zip->getNameIndex($index);
            if (!is_string($name)) {
                continue;
            }

            $relative = flute_vendor_relative_entry($name, $prefix);
            if ($relative === null) {
                continue;
            }

            if (!flute_vendor_write_entry($zip, $name, $root . '/' . $relative)) {
                $zip->close();
                $state['extract_index'] = $index;

                return flute_vendor_fail($state, 'Failed to write ' . $relative);
            }
        }

        $zip->close();

        $state['extract_index'] = $index;
        if ($index >= (int) $state['extract_total']) {
            $state['phase'] = 'swap';
        }

        return $state;
    }

    function flute_vendor_phase_swap(string $basePath, array $state): array
    {
        $fresh = flute_vendor_extract_root($basePath) . '/vendor';

        if (!is_file($fresh . '/autoload.php')) {
            return flute_vendor_fail($state, 'The extracted archive has no vendor/autoload.php.');
        }

        $mismatch = flute_vendor_lock_mismatch($basePath, $fresh);
        if ($mismatch !== null) {
            // Nothing resumes from here: a retry starts over, and a vendor uploaded by hand ends the installer for good.
            flute_vendor_rrmdir(flute_vendor_workdir($basePath), microtime(true) + 5);

            return flute_vendor_fail(
                $state,
                'The downloaded dependencies belong to another version of Flute: composer.lock asks for '
                . $mismatch
                . '. Run "composer install", or upload vendor from the archive of this version.',
            );
        }

        $live = $basePath . 'vendor';

        if (is_dir($live)) {
            $stash = $basePath . 'vendor.__replaced__' . date('Ymd-His');
            if (!@rename($live, $stash)) {
                return flute_vendor_fail($state, 'Cannot move the existing vendor directory aside.');
            }
            $state['stash'] = basename($stash);
        }

        if (!@rename($fresh, $live)) {
            if (is_string($state['stash'])) {
                @rename($basePath . $state['stash'], $live);
                $state['stash'] = null;
            }

            return flute_vendor_fail($state, 'Cannot move the downloaded vendor directory into place.');
        }

        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }

        $state['phase'] = 'cleanup';
        $state['message'] = 'Finishing up';

        return $state;
    }

    function flute_vendor_phase_cleanup(string $basePath, array $state, float $deadline): array
    {
        if (is_string($state['stash']) && $state['stash'] !== '') {
            if (!flute_vendor_rrmdir($basePath . $state['stash'], $deadline)) {
                return $state;
            }
            $state['stash'] = null;
        }

        if (!flute_vendor_rrmdir(flute_vendor_workdir($basePath), $deadline)) {
            return $state;
        }

        $state['phase'] = 'done';
        $state['message'] = 'Dependencies are installed.';

        return $state;
    }
}
