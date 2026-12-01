<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Logs\Services\Concerns;

/**
 * In-memory cache for parsed log data and stats; relies on sanitizeLogFileName() from the host class.
 */
trait ManagesLogCache
{
    protected array $logCache = [];

    protected int $cacheLifetime = 60;

    protected function getCacheKey(string $logFile, int $lines): string
    {
        $logFile = $this->sanitizeLogFileName($logFile);
        $logPath = path('storage/logs/' . $logFile);
        $lastModified = file_exists($logPath) ? filemtime($logPath) : 0;

        return $logFile . '_' . $lines . '_' . $lastModified;
    }

    protected function isCacheValid(string $cacheKey): bool
    {
        if (!isset($this->logCache[$cacheKey])) {
            return false;
        }

        $cacheData = $this->logCache[$cacheKey];

        return ( time() - $cacheData['timestamp'] ) < $this->cacheLifetime;
    }

    protected function cacheLogData(string $cacheKey, array $data): void
    {
        $this->logCache[$cacheKey] = [
            'data' => $data,
            'timestamp' => time(),
        ];

        // The file list parses every log in one request: holding them all exhausts memory.
        while (count($this->logCache) > 2) {
            array_shift($this->logCache);
        }
    }

    protected function clearLogCache(string $logFile): void
    {
        foreach ($this->logCache as $key => $data) {
            if (str_starts_with($key, $logFile . '_')) {
                unset($this->logCache[$key]);
            }
        }
    }
}
