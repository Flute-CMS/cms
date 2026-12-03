<?php

declare(strict_types = 1);

namespace Flute\Core\Services;

use Flute\Admin\AdminPanel;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\MigrationLocator;
use Flute\Core\Database\Seeders\SeederRunner;
use Flute\Core\Modules\Translation\Services\TranslationService;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\Router\Router;
use Flute\Core\Scheduler\TaskScheduler;
use Flute\Core\Template\ScopedStyles;
use Flute\Core\Template\Template;
use Throwable;

final class CacheWarmupService
{
    private const NEEDS_WARMUP_FILE = 'storage/app/cache_warmup_needed';

    private const WARMUP_LOCK_FILE = 'storage/app/cache_warmup.lock';

    public function setupCron(TaskScheduler $tasks): void
    {
        if (!config('app.cron_mode')) {
            return;
        }

        $tasks->add('core.cache-warmup', fn() => $this->warmupIfNeeded())->label(
            'admin-diagnostics.scheduler.tasks.cache_warmup',
        );

        // ".!XXXXX" orphans left by interrupted Symfony Filesystem::remove() calls (FPM kills mid-clear).
        $tasks
            ->add('core.cache-orphans', static function (): void {
                foreach (\Flute\Core\Cache\CacheArtifacts::orphanSweepDirs() as $dir) {
                    \Flute\Core\Cache\OrphanSweeper::sweep($dir, 3600);
                }
            })
            ->everyMinutes(15)
            ->label('admin-diagnostics.scheduler.tasks.cache_orphans');
    }

    public function markNeeded(): void
    {
        $path = path(self::NEEDS_WARMUP_FILE);
        @mkdir(dirname($path), 0o755, true);
        @file_put_contents($path, (string) time(), LOCK_EX);
    }

    public function clearNeeded(): void
    {
        @unlink(path(self::NEEDS_WARMUP_FILE));
    }

    public function isNeeded(): bool
    {
        return is_file(path(self::NEEDS_WARMUP_FILE));
    }

    public function warmupIfNeeded(): void
    {
        if (!$this->isNeeded()) {
            return;
        }

        $this->warmup();
    }

    public function warmup(): void
    {
        $lockPath = path(self::WARMUP_LOCK_FILE);

        $handle = FileLockService::acquireLock($lockPath);
        if ($handle === false) {
            return;
        }

        // The marker stays until the routes, the part every request needs, are warm: a failed run is retried next tick.
        $routesWarm = false;

        try {
            try {
                app(ModuleManager::class)->initialize();
            } catch (Throwable $e) {
                logs('cron')->warning($e);
            }

            try {
                // Migrations are never applied from warmup (cron/cache:warmup):
                // DDL belongs to an explicit `php flute migrate` at deploy time.
                $this->warnPendingMigrations();
            } catch (Throwable $e) {
                logs('cron')->warning($e);
            }

            try {
                app(Template::class);
            } catch (Throwable $e) {
                logs('cron')->warning($e);
            }

            try {
                $router = app(Router::class);
                $router->warmupCompiledRoutes(false);
                $router->warmupCompiledRoutes(true);
                $routesWarm = true;
            } catch (Throwable $e) {
                logs('cron')->warning($e);
            }

            try {
                $schemaFile = DatabaseConnection::schemaFile();
                $staleSchemaFile = $schemaFile . '.stale';
                if (!is_file($schemaFile) || is_file($staleSchemaFile)) {
                    app(DatabaseConnection::class)->forceRefreshSchema();
                }
            } catch (Throwable $e) {
                logs('cron')->warning($e);
            }

            if (is_cli()) {
                try {
                    $translator = app(TranslationService::class)->getTranslator();
                    foreach ($translator->getFallbackLocales() as $locale) {
                        $translator->getCatalogue($locale);
                    }
                } catch (Throwable $e) {
                    logs('cron')->warning($e);
                }
            }

            try {
                // Pre-compile the SCSS bundles into the live + last-good cache so the first
                // real request reads a hot artifact instead of paying the cold compile cost.
                $this->warmupAssets();
                if (is_cli()) {
                    $this->warmupViews();
                }
            } catch (Throwable $e) {
                logs('cron')->warning($e);
            }

            if ($routesWarm) {
                $this->clearNeeded();
            }
        } finally {
            FileLockService::releaseLock($handle);
        }
    }

    private function warnPendingMigrations(): void
    {
        /** @var DatabaseConnection $db */
        $db = app(DatabaseConnection::class);

        $pending = 0;
        foreach (MigrationLocator::directories() as $directory) {
            $pending += count($db->getPendingMigrations($directory));
        }

        if ($pending > 0) {
            logs('cron')->warning("Pending migrations: {$pending}, run php flute migrate");

            return;
        }

        app(SeederRunner::class)->run();
    }

    public function warmupViews(): int
    {
        try {
            return app(Template::class)->warmupViews() + app(AdminPanel::class)->warmupViews();
        } catch (Throwable $e) {
            logs('templates')->warning('Blade warmup failed: ' . $e->getMessage());

            return 0;
        }
    }

    /**
     * Compile the core SCSS bundles into the live + last-good cache. Never throws — a SCSS
     * error must not abort the surrounding warmup/optimize step.
     */
    public function warmupAssets(): void
    {
        try {
            $template = app(Template::class);
            $assets = $template->getTemplateAssets();
            $assets->warmCoreScssBundles();
            ScopedStyles::warmup($assets);

            // Opt-in via config('assets.bundle'): when disabled this is a no-op, so the site stays byte-identical.
            if ($assets->isBundlingEnabled()) {
                $assets->warmCoreAssetBundles();
            }
        } catch (Throwable $e) {
            logs('cron')->warning('Asset warmup failed: ' . $e->getMessage());
        }
    }
}
