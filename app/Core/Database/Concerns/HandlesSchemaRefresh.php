<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Concerns;

use Flute\Core\Cache\CacheKeys;
use Flute\Core\Cache\SWRQueue;
use Flute\Core\Database\Entities\Module;
use Throwable;

trait HandlesSchemaRefresh
{
    /**
     * True only during an explicit refresh (cache:warmup, module install/uninstall); it bypasses the role-loss guard in CLI.
     * Web (FPM) refreshes keep the guard and may only drop roles whose entity class is gone.
     */
    protected bool $schemaForceRefreshing = false;

    public function forceRefreshSchema(array $extraModules = []): void
    {
        logs()->info('Force refreshing ORM schema');

        // Keep the live schema in place while recompiling: workers keep serving it and the regression guard compares against it.
        @unlink(self::schemaFpCacheFile());

        $this->entitiesDirs = [self::ENTITIES_DIR];

        $moduleKeys = [];

        try {
            $cached = cache()->get(CacheKeys::modulesAllDb(), []);
            if (is_array($cached)) {
                foreach ($cached as $row) {
                    $key = $row['key'] ?? null;
                    $status = $row['status'] ?? null;
                    if (is_string($key) && $key !== '' && $status !== 'notinstalled') {
                        $moduleKeys[$key] = true;
                    }
                }
            }
        } catch (Throwable $e) {
            logs('database')->debug('Cached module list unavailable during schema refresh: ' . $e->getMessage());
        }

        if (empty($moduleKeys)) {
            try {
                $modules = Module::findAll();
                foreach ($modules as $module) {
                    if ($module->status !== 'notinstalled') {
                        $moduleKeys[$module->key] = true;
                    }
                }
            } catch (Throwable $e) {
                logs('database')->debug('Database module list unavailable during schema refresh: ' . $e->getMessage());
            }
        }

        foreach ($extraModules as $k) {
            if (is_string($k) && $k !== '') {
                $moduleKeys[$k] = true;
            }
        }

        foreach (array_keys($moduleKeys) as $moduleKey) {
            $candidates = [
                path("app/Modules/{$moduleKey}/database/Entities"),
                path("app/Modules/{$moduleKey}/Database/Entities"),
            ];

            foreach ($candidates as $entitiesDir) {
                if (is_dir($entitiesDir)) {
                    $this->entitiesDirs[] = $entitiesDir;

                    break;
                }
            }
        }

        $this->schemaForceRefreshing = true;
        try {
            $this->recompileOrmSchema(false);
        } finally {
            $this->schemaForceRefreshing = false;
        }

        @unlink(self::schemaFile() . '.stale');
        @unlink(self::schemaMetaFile() . '.stale');

        logs()->info('ORM schema refreshed successfully');
    }

    public function forceRefreshSchemaDeferred(array $extraModules = []): void
    {
        if (function_exists('is_cli') && is_cli()) {
            $this->forceRefreshSchema($extraModules);

            return;
        }

        if (function_exists('cache_warmup_mark')) {
            cache_warmup_mark();
        }

        foreach ($extraModules as $k) {
            if (is_string($k) && $k !== '') {
                self::$schemaRefreshExtraModules[$k] = true;
            }
        }

        // Queued again even when flagged: a later cache flush in the same request (a second module action) empties
        // the queue, and the queue itself drops a duplicate.
        self::$schemaRefreshQueued = true;

        SWRQueue::queue('database.force_refresh_schema', function (): void {
            $modules = array_keys(self::$schemaRefreshExtraModules);

            self::$schemaRefreshExtraModules = [];
            self::$schemaRefreshQueued = false;

            $this->forceRefreshSchema($modules);
        });
    }

    private function queueDeferredSchemaRefresh(): void
    {
        if (self::$schemaRefreshQueued) {
            return;
        }

        $this->forceRefreshSchemaDeferred();
    }
}
