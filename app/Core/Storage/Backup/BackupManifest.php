<?php

declare(strict_types = 1);

namespace Flute\Core\Storage\Backup;

/**
 * Assembles the offsite-backup manifest as pure data, so it is unit-testable without mysqldump or a real backend.
 * Best-effort: a missing source yields an empty section and never throws, so the backup still runs.
 */
final class BackupManifest
{
    private const UPLOADS_LISTED = 1000;

    public function __construct(
        private string $basePath,
    ) {
        $this->basePath = rtrim($this->basePath, DIRECTORY_SEPARATOR . '/') . DIRECTORY_SEPARATOR;
    }

    /**
     * @param array<string, mixed> $overrides section overrides (e.g. database result)
     * @return array<string, mixed>
     */
    public function build(array $overrides = []): array
    {
        $manifest = [
            'meta' => $this->meta(),
            'database' => $overrides['database'] ?? ['file' => null, 'dumped' => false],
            'uploads' => $this->uploads(),
            'env_keys' => $this->envKeys(),
            'composer' => $this->composer(),
        ];

        return $manifest;
    }

    /**
     * @return array<string, mixed>
     */
    private function meta(): array
    {
        $appUrl = '';
        if (function_exists('config')) {
            try {
                $appUrl = (string) config('app.url');
            } catch (\Throwable) {
                $appUrl = '';
            }
        }

        return [
            'created_at' => gmdate('c'),
            'app_url' => $appUrl,
            'app_env' => (string) ( $_ENV['APP_ENV'] ?? getenv('APP_ENV') ?: 'production' ),
            'php_version' => PHP_VERSION,
            'flute_version' => $this->composerPackageName(),
        ];
    }

    /**
     * The archive holds the files themselves; the manifest names at most UPLOADS_LISTED of them.
     *
     * @return array<string, mixed>
     */
    private function uploads(): array
    {
        $dir = $this->basePath . 'public' . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'uploads';

        if (!is_dir($dir)) {
            return ['count' => 0, 'files' => [], 'truncated' => false];
        }

        $files = [];
        $count = 0;
        $base = str_replace('\\', '/', $this->basePath);
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(
            $dir,
            \FilesystemIterator::SKIP_DOTS,
        ));

        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }
            if (++$count <= self::UPLOADS_LISTED) {
                $files[] = str_replace($base, '', str_replace('\\', '/', $file->getPathname()));
            }
        }

        sort($files);

        return ['count' => $count, 'files' => $files, 'truncated' => $count > self::UPLOADS_LISTED];
    }

    /**
     * Only env var KEYS are kept; values are discarded so the manifest never carries secrets.
     *
     * @return list<string>
     */
    private function envKeys(): array
    {
        $envFile = $this->basePath . '.env';
        $keys = [];

        if (is_file($envFile) && is_readable($envFile)) {
            $lines = @file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#')) {
                    continue;
                }
                $eq = strpos($line, '=');
                if ($eq === false) {
                    continue;
                }
                $key = trim(substr($line, 0, $eq));
                if ($key !== '') {
                    $keys[] = $key;
                }
            }
        }

        $keys = array_values(array_unique($keys));
        sort($keys);

        return $keys;
    }

    /**
     * @return array<string, mixed>
     */
    private function composer(): array
    {
        $lockFile = $this->basePath . 'composer.lock';

        if (!is_file($lockFile) || !is_readable($lockFile)) {
            return ['lock_hash' => null, 'packages' => []];
        }

        $raw = @file_get_contents($lockFile);
        if ($raw === false) {
            return ['lock_hash' => null, 'packages' => []];
        }

        $hash = hash('sha256', $raw);
        $packages = [];

        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            foreach ((array) ( $decoded['packages'] ?? [] ) as $pkg) {
                if (isset($pkg['name'], $pkg['version'])) {
                    $packages[(string) $pkg['name']] = (string) $pkg['version'];
                }
            }
        }

        return ['lock_hash' => $hash, 'packages' => $packages];
    }

    private function composerPackageName(): string
    {
        $composerJson = $this->basePath . 'composer.json';
        if (is_file($composerJson)) {
            $decoded = json_decode((string) @file_get_contents($composerJson), true);
            if (is_array($decoded) && isset($decoded['version'])) {
                return (string) $decoded['version'];
            }
        }

        return '';
    }
}
