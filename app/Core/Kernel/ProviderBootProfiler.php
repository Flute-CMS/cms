<?php

declare(strict_types = 1);

/**
 * @author Flames <flamesworkk@gmail.com>
 *
 * @copyright 2026 Flute
 */

namespace Flute\Core\Kernel;

use Flute\Core\Cache\SWRQueue;
use Throwable;

/**
 * Samples and aggregates service-provider boot times into the cache.
 */
final class ProviderBootProfiler
{
    /**
     * Save provider boot times to statistics cache.
     *
     * @param array<string, float> $bootTimes
     */
    public function save(array $bootTimes): void
    {
        if (empty($bootTimes) || !function_exists('cache')) {
            return;
        }

        if (mt_rand(1, 50) !== 1) {
            return;
        }

        SWRQueue::queue('app.provider_boot_times', static function () use ($bootTimes): void {
            try {
                $cacheKey = 'providers.boot_times_stats';
                $maxSamples = 100;

                $stats = cache()->get($cacheKey, [
                    'samples' => [],
                    'providers' => [],
                    'last_updated' => null,
                ]);

                $timestamp = time();
                $stats['samples'][] = [
                    'time' => $timestamp,
                    'data' => $bootTimes,
                    'total' => array_sum($bootTimes),
                ];

                if (count($stats['samples']) > $maxSamples) {
                    $stats['samples'] = array_slice($stats['samples'], -$maxSamples);
                }

                foreach ($bootTimes as $provider => $time) {
                    $slash = strrpos($provider, '\\');
                    $shortName = $slash === false ? $provider : substr($provider, $slash + 1);
                    if (!isset($stats['providers'][$shortName])) {
                        $stats['providers'][$shortName] = [];
                    }
                    $stats['providers'][$shortName][] = $time;

                    if (count($stats['providers'][$shortName]) > $maxSamples) {
                        $stats['providers'][$shortName] = array_slice($stats['providers'][$shortName], -$maxSamples);
                    }
                }

                $stats['last_updated'] = $timestamp;

                cache()->set($cacheKey, $stats, 86400 * 7);
            } catch (Throwable) {
                // @mago-expect lint:no-empty-catch-clause — performance statistics are best effort.
            }
        });
    }

    public function getStats(): array
    {
        try {
            if (!function_exists('cache')) {
                return [];
            }

            return cache()->get('providers.boot_times_stats', []);
        } catch (Throwable $e) {
            return [];
        }
    }
}
