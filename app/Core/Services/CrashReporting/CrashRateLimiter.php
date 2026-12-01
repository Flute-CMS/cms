<?php

declare(strict_types = 1);

namespace Flute\Core\Services\CrashReporting;

use Flute\Core\App;
use Flute\Core\Cache\AbstractCacheDriver;
use Flute\Core\Cache\CacheManager;
use Flute\Core\Services\ConfigurationService;
use RuntimeException;

class CrashRateLimiter
{
    private const RATE_LIMIT_FILE_TTL = 300;
    private const HOURLY_LIMIT = 10;

    public function checkRateLimit(string $fingerprint): bool
    {
        try {
            $cache = $this->tryCacheAdapter();
            if ($cache instanceof AbstractCacheDriver) {
                $fpKey = 'crash_report:' . $fingerprint;
                if ($cache->has($fpKey)) {
                    return false;
                }
                $cache->set($fpKey, 1, self::RATE_LIMIT_FILE_TTL);

                $hourlyKey = 'crash_report_hourly_count';
                $count = (int) $cache->get($hourlyKey, 0);

                if ($count >= self::HOURLY_LIMIT) {
                    return false;
                }

                $cache->set($hourlyKey, $count + 1, 3600);

                return true;
            }
        } catch (\Throwable) {
            // @mago-expect lint:no-empty-catch-clause — crash reporting must never raise from the reporting path.
        }

        $rateLimitDir = $this->getRateLimitDir();

        if ($rateLimitDir === null) {
            return true;
        }

        $fpFile = $rateLimitDir . '/crash_' . $fingerprint;
        $mtime = is_file($fpFile) ? @filemtime($fpFile) : false;
        if ($mtime !== false && ( time() - $mtime ) < self::RATE_LIMIT_FILE_TTL) {
            return false;
        }

        $hourlyFile = $rateLimitDir . '/crash_hourly_count';
        $data = null;

        if (is_file($hourlyFile)) {
            $hourlyRaw = @file_get_contents($hourlyFile);
            $data = [];
            if (is_string($hourlyRaw) && $hourlyRaw !== '') {
                $parsed = json_decode($hourlyRaw, true);
                if (is_array($parsed)) {
                    $data = $parsed;
                }
            }
            $hour = (string) ( $data['hour'] ?? '' );
            $count = (int) ( $data['count'] ?? 0 );

            if ($hour === date('YmdH')) {
                if ($count >= self::HOURLY_LIMIT) {
                    return false;
                }
                $count++;
            } else {
                $hour = date('YmdH');
                $count = 1;
            }
            $data = ['hour' => $hour, 'count' => $count];
        } else {
            $data = ['hour' => date('YmdH'), 'count' => 1];
        }

        @file_put_contents($hourlyFile, json_encode($data));
        @touch($fpFile);

        return true;
    }

    private function tryCacheAdapter(): ?AbstractCacheDriver
    {
        try {
            $app = App::getInstance();
            if (!$app->has(CacheManager::class)) {
                return null;
            }

            /** @var CacheManager $manager */
            $manager = $app->get(CacheManager::class);
            try {
                return $manager->getAdapter();
            } catch (RuntimeException) {
                if (!$app->has(ConfigurationService::class)) {
                    return null;
                }

                /** @var ConfigurationService $configuration */
                $configuration = $app->get(ConfigurationService::class);
                $rawCache = $configuration->get('cache');
                $cacheConfig = [];
                if (is_array($rawCache)) {
                    $cacheConfig = $rawCache;
                }

                return $manager->create($cacheConfig);
            }
        } catch (\Throwable) {
            return null;
        }
    }

    private function getRateLimitDir(): ?string
    {
        $dir = CrashPaths::resolveBasePath() . '/storage/crash-reports';

        if (!is_dir($dir) && !@mkdir($dir, 0o755, true)) {
            return null;
        }

        return $dir;
    }
}
