<?php

declare(strict_types = 1);

namespace Flute\Core\Update\Runner;

use Composer\Semver\Semver;
use Flute\Core\App;
use Flute\Core\Cache\CacheManager;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Runtime\WorkerRuntime;
use Flute\Core\Services\ConfigurationService;
use Flute\Core\Template\Template;
use Flute\Core\Update\Exceptions\InvalidReleaseManifestException;
use Flute\Core\Update\Package\ReleaseManifest;
use Flute\Core\Update\Updaters\CmsPackageRecord;
use RuntimeException;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;
use Throwable;

/** The last update step: record what is installed, drop the caches, clean what the update left behind. */
final class UpdateFinisher
{
    public const HISTORY = 'storage/app/update/history.json';

    /** FluteUpdateSwitch::BACKUP, which this process may not have loaded. */
    private const BACKUPS = 'storage/app/update/backup';

    /** Parked versions kept for a restore, newest first. */
    private const KEEP = 2;

    private const PARKED = '/\.flute-(\d+\.\d+\.\d+(?:-[0-9A-Za-z.]+)?)-([0-9a-f]{8})$/';

    public function __construct(
        private readonly string $basePath,
        private readonly App $app,
    ) {
    }

    /**
     * @param array<string, mixed> $j
     * @return array<string, mixed>
     */
    public function finish(array $j): array
    {
        $restore = ( $j['mode'] ?? 'update' ) === 'restore';
        $stage = $restore ? null : $this->path((string) ( $j['paths']['stage'] ?? '' ));
        $record = new CmsPackageRecord($this->basePath);
        $json = (string) @file_get_contents(
            $stage === null ? $record->releaseFile((string) $j['to']) : $stage . '/' . ReleaseManifest::FILE,
        );

        try {
            $manifest = ReleaseManifest::fromJson($json);
        } catch (InvalidReleaseManifestException $e) {
            throw new RuntimeException('stage_missing: ' . $e->getMessage(), 0, $e);
        }

        // A throw here rolls the update back: nothing may be recorded as installed before the last thing that can throw.
        foreach ([$this->clearCaches(...), cache_bump_epoch(...), WorkerRuntime::restartAll(...)] as $task) {
            try {
                $task();
            } catch (Throwable $e) {
                $j = AppSteps::log($j, 'cache_reset_failed', $e->getMessage());
            }
        }
        $this->addHistory($j);
        $record->recordRelease($manifest, $json, $stage);

        foreach ([...$this->leftovers($j), ...$this->oldVersions($manifest)] as $path) {
            try {
                ( new Filesystem() )->remove($this->path($path));
            } catch (IOException $e) {
                $j = AppSteps::log($j, 'cleanup_failed', $path . ': ' . $e->getMessage());
            }
        }

        return AppSteps::log($j, 'finished', 'The site runs ' . (string) $j['to'] . '.');
    }

    /** @param array<string, mixed> $j */
    private function addHistory(array $j): void
    {
        $file = $this->path(self::HISTORY);
        $history = json_decode((string) @file_get_contents($file), true);
        $history = is_array($history) ? $history : [];
        $history[] = [
            'id' => (string) $j['id'],
            'mode' => (string) ( $j['mode'] ?? 'update' ),
            'from' => (string) ( $j['from'] ?? '' ),
            'to' => (string) $j['to'],
            'at' => time(),
        ];

        $tmp = $file . '.tmp.' . getmypid();
        if (
            @file_put_contents($tmp, json_encode(array_slice($history, -20), \JSON_UNESCAPED_SLASHES)) === false
            || !@rename($tmp, $file)
        ) {
            @unlink($tmp);

            throw new RuntimeException('history_unwritable: ' . self::HISTORY);
        }
    }

    /**
     * @param array<string, mixed> $j
     * @return list<string>
     */
    private function leftovers(array $j): array
    {
        $paths = [];
        foreach (['stage', 'runner'] as $key) {
            if (is_string($j['paths'][$key] ?? null) && $j['paths'][$key] !== '') {
                $paths[] = $j['paths'][$key];
            }
        }
        if (is_string($j['paths']['archive'] ?? null) && $j['paths']['archive'] !== '') {
            $paths[] = dirname($j['paths']['archive']);
        }

        return $paths;
    }

    /**
     * Parked dirs of versions beyond the newest KEEP, with the file backups of the updates that parked them.
     *
     * @return list<string>
     */
    private function oldVersions(ReleaseManifest $manifest): array
    {
        $parked = [];
        foreach ([...$manifest->owned['dirs'], ...$manifest->owned['data']] as $owned) {
            $parent = dirname($owned) === '.' ? '' : dirname($owned) . '/';
            foreach (glob($this->path($parent . '.' . basename($owned) . '.flute-*'), \GLOB_ONLYDIR) ?: [] as $dir) {
                if (preg_match(self::PARKED, $dir, $match) === 1) {
                    $parked[$match[1]][] = [$parent . basename($dir), $match[2]];
                }
            }
        }

        $versions = Semver::rsort(array_map(strval(...), array_keys($parked)));
        $old = [];
        foreach (array_slice($versions, self::KEEP) as $version) {
            foreach ($parked[$version] as [$dir, $id8]) {
                $old[] = $dir;
                foreach (glob($this->path(self::BACKUPS . '/' . $id8 . '*'), \GLOB_ONLYDIR) ?: [] as $backup) {
                    $old[] = self::BACKUPS . '/' . basename($backup);
                }
            }
        }

        return array_values(array_unique($old));
    }

    private function clearCaches(): void
    {
        if ($this->app->has(CacheManager::class)) {
            try {
                $this->app->get(CacheManager::class)->getAdapter()->clear();
            } catch (Throwable $e) {
                logs()->warning('Engine update could not clear the cache: ' . $e->getMessage());
            }
        }

        if ($this->app->has(ConfigurationService::class)) {
            $this->app->get(ConfigurationService::class)->invalidateCompiledCache();
        }

        if ($this->app->has(DatabaseConnection::class)) {
            $this->app->get(DatabaseConnection::class)->forceRefreshSchemaDeferred();
        }

        // A new Blade compiler would take what the old one wrote for fresh.
        array_map(unlink(...), glob(Template::compiledDirectory() . '/*.php') ?: []);
    }

    private function path(string $relative): string
    {
        return rtrim($this->basePath, '/') . '/' . $relative;
    }
}
