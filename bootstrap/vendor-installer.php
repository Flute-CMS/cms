<?php

declare(strict_types = 1);

/**
 * Runs when vendor/ is missing: plain PHP only (ext-zip, cURL or allow_url_fopen), no vendor/ libraries.
 *
 * Work is sliced across polled requests to fit a 30 s max_execution_time.
 */

require_once __DIR__ . '/vendor-http.php';
require_once __DIR__ . '/vendor-archive.php';
require_once __DIR__ . '/vendor-phases.php';
require_once __DIR__ . '/maintenance-gate.php';

if (!function_exists('flute_vendor_repo')) {
    function flute_vendor_repo(): array
    {
        return ['owner' => 'Flute-CMS', 'name' => 'cms'];
    }

    function flute_vendor_workdir(string $basePath): string
    {
        return $basePath . 'storage/app/temp/vendor-install';
    }

    function flute_vendor_archive_path(string $basePath): string
    {
        return flute_vendor_workdir($basePath) . '/vendor.zip';
    }

    function flute_vendor_extract_root(string $basePath): string
    {
        return flute_vendor_workdir($basePath) . '/extract';
    }

    function flute_vendor_state_file(string $basePath): string
    {
        return $basePath . 'storage/app/.vendor-install.json';
    }

    function flute_vendor_lock_file(string $basePath): string
    {
        return $basePath . 'storage/app/.vendor-install.lock';
    }

    function flute_vendor_installed(string $basePath): bool
    {
        return is_file($basePath . 'vendor/autoload.php');
    }

    /**
     * Blocking environment problems; empty when the install can proceed.
     *
     * @return string[]
     */
    function flute_vendor_requirements(string $basePath): array
    {
        $problems = [];

        if (!class_exists('ZipArchive')) {
            $problems[] = flute_service_text('req_zip');
        }

        $urlFopen = (string) ini_get('allow_url_fopen');
        if (!function_exists('curl_init') && ( $urlFopen === '' || $urlFopen === '0' )) {
            $problems[] = flute_service_text('req_http');
        }

        if (!is_writable($basePath)) {
            $problems[] = flute_service_text('req_root');
        }

        $storage = $basePath . 'storage/app';
        if (!is_dir($storage) || !is_writable($storage)) {
            $problems[] = flute_service_text('req_storage');
        }

        return $problems;
    }

    function flute_vendor_default_state(): array
    {
        return [
            'phase' => 'resolve',
            'message' => 'Preparing…',
            'tag' => null,
            'asset' => null,
            'url' => null,
            'size' => 0,
            'downloaded' => 0,
            'stalled' => 0,
            'sha256' => null,
            'prefix' => null,
            'extract_index' => 0,
            'extract_total' => 0,
            'stash' => null,
            'error' => null,
            'started_at' => time(),
            'updated_at' => time(),
        ];
    }

    function flute_vendor_state(string $basePath): array
    {
        $raw = @file_get_contents(flute_vendor_state_file($basePath));
        if (!is_string($raw) || $raw === '') {
            return flute_vendor_default_state();
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded + flute_vendor_default_state() : flute_vendor_default_state();
    }

    function flute_vendor_save_state(string $basePath, array $state): array
    {
        $state['updated_at'] = time();
        @file_put_contents(
            flute_vendor_state_file($basePath),
            json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
        );

        return $state;
    }

    function flute_vendor_reset(string $basePath): void
    {
        @unlink(flute_vendor_state_file($basePath));
        flute_vendor_rrmdir(flute_vendor_workdir($basePath), microtime(true) + 10);
    }

    function flute_vendor_fail(array $state, string $message): array
    {
        $state['phase'] = 'error';
        $state['error'] = $message;
        $state['message'] = $message;

        return $state;
    }

    /**
     * Slice budget: under max_execution_time so the request returns instead of being killed mid-write.
     */
    function flute_vendor_deadline(): float
    {
        $limit = (int) ini_get('max_execution_time');
        if ($limit <= 0) {
            $limit = 30;
        }

        return microtime(true) + (float) max(5, min(20, (int) ( $limit * 0.6 )));
    }

    /**
     * Runs one slice and returns the state; a caller that loses the lock gets it unchanged.
     */
    function flute_vendor_tick(string $basePath): array
    {
        if (flute_vendor_installed($basePath)) {
            $state = flute_vendor_state($basePath);
            $state['phase'] = 'done';
            $state['message'] = 'Dependencies are installed.';

            return $state;
        }

        $problems = flute_vendor_requirements($basePath);
        if ($problems !== []) {
            return flute_vendor_fail(flute_vendor_state($basePath), implode(' ', $problems));
        }

        // Held for the whole slice: a composer run (or its vendor restore) owns vendor/ while it holds this lock.
        $composerDir = $basePath . 'storage/composer';
        if (!is_dir($composerDir)) {
            @mkdir($composerDir, 0o775, true);
        }

        $composerLock = @fopen($composerDir . '/lock', 'c+');
        if ($composerLock === false) {
            return flute_vendor_fail(
                flute_vendor_state($basePath),
                'Cannot open the composer lock in storage/composer.',
            );
        }

        if (!@flock($composerLock, LOCK_EX | LOCK_NB)) {
            @fclose($composerLock);

            return flute_vendor_state($basePath);
        }

        $handle = @fopen(flute_vendor_lock_file($basePath), 'c+');
        if ($handle === false) {
            @flock($composerLock, LOCK_UN);
            @fclose($composerLock);

            return flute_vendor_fail(flute_vendor_state($basePath), 'Cannot create the install lock in storage/app.');
        }

        if (!@flock($handle, LOCK_EX | LOCK_NB)) {
            @fclose($handle);
            @flock($composerLock, LOCK_UN);
            @fclose($composerLock);

            return flute_vendor_state($basePath);
        }

        @set_time_limit(0);

        $deadline = flute_vendor_deadline();
        $state = flute_vendor_state($basePath);

        try {
            while (microtime(true) < $deadline) {
                $phase = $state['phase'];

                if ($phase === 'done' || $phase === 'error') {
                    break;
                }

                $state = flute_vendor_run_phase($basePath, $state, $deadline);

                // A phase that used its budget stays on the same step; the next poll resumes from the stored offset.
                if ($state['phase'] === $phase) {
                    break;
                }
            }
        } catch (Throwable $e) {
            $state = flute_vendor_fail($state, 'Unexpected failure: ' . $e->getMessage());
        } finally {
            $state = flute_vendor_save_state($basePath, $state);

            @flock($handle, LOCK_UN);
            @fclose($handle);
            @flock($composerLock, LOCK_UN);
            @fclose($composerLock);
        }

        return $state;
    }
}
