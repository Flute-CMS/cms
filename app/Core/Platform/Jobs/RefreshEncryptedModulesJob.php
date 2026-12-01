<?php

declare(strict_types = 1);

namespace Flute\Core\Platform\Jobs;

use Flute\Core\Platform\Storage\PlatformInstallationStore;
use Flute\Core\Platform\Update\InstallationGrantCache;
use Flute\Core\Platform\Update\PackageTarget;
use Flute\Core\Platform\Update\PlatformUpdaterService;
use Flute\Core\Queue\Contracts\JobInterface;
use Flute\Core\Queue\QueueService;
use Flute\Core\Resilience\Locks;
use Flute\Core\Update\Package\PackageRuntime;
use Throwable;

/** Downloads again, at the version on disk, every encoded module whose package no longer fits {@see PackageTarget}. */
final class RefreshEncryptedModulesJob implements JobInterface
{
    public const TIMEOUT = 3600;

    private const LOCK = 'platform.refresh-encrypted-modules';

    private const ATTEMPTS = 12;

    private const RETRY = 900;

    /** An outdated licence check still runs: a site that may not download waits longer before it asks again. */
    private const GUARD_RETRY = 3600;

    /**
     * Cron calls this every minute, so a switched `app.url` is followed within one; a run that fails is queued
     * again {@see RETRY} seconds later at the earliest.
     */
    public static function queueIfStale(): void
    {
        try {
            if (self::stale(null) !== [] && Locks::acquire(self::LOCK . '.queued', self::RETRY) !== null) {
                app(QueueService::class)->push(self::class, []);
            } elseif (self::outdated() !== [] && Locks::acquire(self::LOCK . '.guard', self::GUARD_RETRY) !== null) {
                app(QueueService::class)->push(self::class, []);
            }
        } catch (Throwable $e) {
            logs('platform')->warning('Encoded module refresh not queued: ' . $e->getMessage());
        }
    }

    public function handle(array $payload): void
    {
        $web = isset($payload['runtime']) ? PackageRuntime::fromQueue($payload['runtime']) : null;
        $result = $this->refresh($web);
        $attempt = (int) ( $payload['attempt'] ?? 0 ) + 1;
        if ($result['retry_after'] !== null && $attempt < self::ATTEMPTS) {
            app(QueueService::class)->push(self::class, ['attempt' => $attempt] + $payload, $result['retry_after']);
        }
    }

    /**
     * @param PackageRuntime|null $web the site's runtime when a web request asks; null from cron, whose CLI PHP may
     *                                 differ from the site's, so each package is fetched for the runtime it was built for
     * @return array{refreshed: list<string>, failed: array<string, string>, retry_after: ?int, busy: bool}
     */
    public function refresh(?PackageRuntime $web): array
    {
        $result = ['refreshed' => [], 'failed' => [], 'retry_after' => null, 'busy' => false];
        $due = self::due($web);
        if ($due === [] || !app(PlatformInstallationStore::class)->isActivated()) {
            return $result;
        }

        $lock = Locks::acquire(self::LOCK, self::TIMEOUT);
        if ($lock === null) {
            return ['busy' => true] + $result;
        }
        try {
            $updater = app(PlatformUpdaterService::class);
            foreach (self::due($web) as $directory => $marker) {
                $module = basename($directory);
                $version = self::version($directory);
                if ($version === null) {
                    $result['failed'][$module] = 'module.json has no version';
                    continue;
                }
                try {
                    $outcome = $updater->update(
                        strtolower($module),
                        'module',
                        $version,
                        $web ?? self::builtFor($marker),
                    );
                } catch (Throwable $e) {
                    $outcome = ['ok' => false, 'message' => $e->getMessage()];
                }
                if (is_int($outcome['retry_after'] ?? null)) {
                    $result['retry_after'] = max($result['retry_after'] ?? 0, $outcome['retry_after']);
                } elseif ($outcome['ok']) {
                    $result['refreshed'][] = $module;
                } else {
                    $result['failed'][$module] = $outcome['message'];
                    logs('platform')->warning('Encoded module not downloaded again', [
                        'module' => $module,
                        'error' => $outcome['message'],
                    ]);
                }
            }
        } finally {
            $lock->release();
        }

        return $result;
    }

    /** @return array<string, mixed> marker by module directory */
    private static function stale(?PackageRuntime $web): array
    {
        $stale = [];
        foreach (PackageTarget::scan($web) as $directory => $package) {
            if ($package['state'] === PackageTarget::Stale) {
                $stale[$directory] = $package['marker'];
            }
        }

        return $stale;
    }

    /** @return array<string, mixed> marker by module directory */
    private static function due(?PackageRuntime $web): array
    {
        return self::stale($web) + ( $web === null ? self::outdated() : [] );
    }

    /** @return array<string, mixed> marker by module directory */
    private static function outdated(): array
    {
        $token = app(PlatformInstallationStore::class)->installationToken();
        $grant = $token === null
            ? null
            : InstallationGrantCache::read(storage_path(InstallationGrantCache::DIRECTORY), $token);
        $guard = is_int($grant['guard'] ?? null) ? $grant['guard'] : 0;
        if ($guard === 0) {
            return [];
        }

        $outdated = [];
        foreach (PackageTarget::scan(null) as $directory => $package) {
            if ($package['state'] === PackageTarget::Fresh && PackageTarget::behind($package['marker'], $guard)) {
                $outdated[$directory] = $package['marker'];
            }
        }

        return $outdated;
    }

    private static function version(string $directory): ?string
    {
        $json = json_decode((string) @file_get_contents($directory . '/module.json'), true);

        return is_string($json['version'] ?? null) && $json['version'] !== '' ? $json['version'] : null;
    }

    private static function builtFor(mixed $marker): PackageRuntime
    {
        $current = PackageRuntime::current();
        if (!is_array($marker) || !is_string($marker['php'] ?? null) || !is_string($marker['ts'] ?? null)) {
            return $current;
        }

        return new PackageRuntime($marker['php'], $marker['ts'], $current->ionCube, $current->worker);
    }
}
