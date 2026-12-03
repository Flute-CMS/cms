<?php

declare(strict_types = 1);

namespace Flute\Core\Cache\Concerns;

use Flute\Core\Services\FileLockService;
use Symfony\Component\Cache\PruneableInterface;
use Throwable;

trait PrunesCacheStorage
{
    /**
     * Prune expired entries from the main + stale adapters (when the adapter
     * supports it) and delete stale callback/tag lock files.
     *
     * @param int $lockMaxAge max age of *.lock files in seconds
     * @return int number of pruned adapters + removed lock files
     */
    public function prune(int $lockMaxAge = 3600): int
    {
        $count = 0;

        foreach ([$this->cache, $this->staleCache] as $adapter) {
            if (!$adapter instanceof PruneableInterface) {
                continue;
            }

            try {
                if ($adapter->prune()) {
                    $count++;
                }
            } catch (Throwable $e) {
                $this->logger->debug('Cache adapter prune failed', ['exception' => $e]);
            }
        }

        return $count + $this->pruneLockFiles($lockMaxAge);
    }

    private function pruneLockFiles(int $maxAge): int
    {
        $lockDir = FileLockService::directory();

        if (!is_dir($lockDir)) {
            return 0;
        }

        $removed = 0;
        $threshold = time() - max(60, $maxAge);

        foreach (glob($lockDir . '/*.lock') ?: [] as $file) {
            $mtime = @filemtime($file);

            if ($mtime !== false && $mtime < $threshold && @unlink($file)) {
                $removed++;
            }
        }

        return $removed;
    }
}
