<?php

declare(strict_types = 1);

namespace Flute\Core\Update\Updaters;

use Flute\Core\Update\Package\ReleaseManifest;
use RuntimeException;

final class CmsPackageRecord
{
    public const INSTALLED = 'storage/app/update/installed-release.json';

    public const RELEASES = 'storage/app/update/releases';

    private readonly string $basePath;

    public function __construct(string $basePath)
    {
        $this->basePath = rtrim($basePath, '/');
    }

    public function previousConfig(): ?string
    {
        $dir = $this->dir() . '/config';

        return is_dir($dir) ? $dir : null;
    }

    /**
     * What an engine update installed: the shipped config, the manifest as `installed-release.json` (the base of the
     * next update) and one copy per version under `releases/`, which a restore to that version reads.
     *
     * @param string|null $rootDir the release tree whose config/ to snapshot; null keeps the snapshot as it is
     */
    public function recordRelease(ReleaseManifest $manifest, string $manifestJson, ?string $rootDir): void
    {
        if ($rootDir !== null) {
            $this->snapshotConfig($rootDir);
        }
        $installed = $this->basePath . '/' . self::INSTALLED;
        $previous = json_decode((string) @file_get_contents($installed), true);
        if (is_array($previous) && is_string($previous['version'] ?? null) && self::isVersion($previous['version'])) {
            $this->writeAtomic($this->releaseFile($previous['version']), (string) file_get_contents($installed));
        }

        $this->writeAtomic($this->releaseFile($manifest->version), $manifestJson);
        $this->writeAtomic($installed, $manifestJson);
    }

    public function releaseFile(string $version): string
    {
        return $this->basePath . '/' . self::RELEASES . '/' . $version . '.json';
    }

    private function snapshotConfig(string $rootDir): void
    {
        $config = $this->dir() . '/config';
        if (!is_dir($config) && !@mkdir($config, 0o755, true) && !is_dir($config)) {
            throw new RuntimeException('Cannot create ' . $config);
        }

        array_map('unlink', glob($config . '/*.php') ?: []);
        foreach (glob($rootDir . '/config/*.php') ?: [] as $file) {
            // Without this copy the next update has no "previous" defaults for the file and adds no new keys to it.
            if (!@copy($file, $config . '/' . basename($file)) && function_exists('logs')) {
                logs()->warning('CMS update could not record the shipped config ' . basename($file));
            }
        }
    }

    private function writeAtomic(string $file, string $contents): void
    {
        $dir = dirname($file);
        $tmp = $file . '.tmp.' . getmypid();
        if (
            !is_dir($dir) && !@mkdir($dir, 0o755, true) && !is_dir($dir)
            || @file_put_contents($tmp, $contents) === false
            || !@rename($tmp, $file)
        ) {
            @unlink($tmp);

            throw new RuntimeException('Cannot write ' . $file);
        }
    }

    private static function isVersion(string $version): bool
    {
        return preg_match('/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.]+)?$/', $version) === 1;
    }

    private function dir(): string
    {
        return $this->basePath . '/storage/app/update/cms-package';
    }
}
