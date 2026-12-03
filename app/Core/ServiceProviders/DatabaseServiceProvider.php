<?php

declare(strict_types = 1);

namespace Flute\Core\ServiceProviders;

use Cycle\ORM\ORM;
use Cycle\ORM\ORMInterface;
use Flute\Core\Cache\CacheKeys;
use Flute\Core\Database\CoreMigrations;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\DatabaseManager;
use Flute\Core\Support\AbstractServiceProvider;
use Throwable;

class DatabaseServiceProvider extends AbstractServiceProvider
{
    public function register(\DI\ContainerBuilder $containerBuilder): void
    {
        $containerBuilder->addDefinitions([
            DatabaseManager::class => \DI\factory(static fn() => DatabaseManager::getInstance()),

            DatabaseConnection::class => \DI\factory(static function (\DI\Container $c) {
                $manager = $c->get(DatabaseManager::class);

                return new DatabaseConnection($manager);
            }),

            ORM::class => \DI\factory(static fn(\DI\Container $c) => $c->get(DatabaseConnection::class)->getOrm()),
            ORMInterface::class => \DI\get(ORM::class),

            'db.connection' => \DI\get(DatabaseConnection::class),
        ]);
    }

    public function boot(\DI\Container $container): void
    {
        if (!is_installed()) {
            return;
        }

        try {
            $conn = $container->get(DatabaseConnection::class);
            $conn->recompileIfNeeded();
            $this->guardPendingMigrations($conn);
        } catch (\RuntimeException $e) {
            // Core providers fail closed: an unreachable database (Cycle's DatabaseException is a RuntimeException)
            // stops the boot like the migrations guard in 'fail' mode.
            throw $e;
        } catch (Throwable $e) {
            logs('database')->warning('Early ORM init failed: ' . $e->getMessage());
        }
    }

    /**
     * Boot guard for unapplied migration FILES.
     *
     * Inspects only the migrations table vs. files on disk — never schema drift —
     * so installs with auto-synced schema and zero migration files are a no-op.
     * Config-gated via database.migrations_guard (off|warn|fail), default 'warn'.
     */
    private function guardPendingMigrations(DatabaseConnection $conn): void
    {
        $mode = strtolower((string) ( config('database.migrations_guard') ?? 'warn' ));

        if ($mode === 'off') {
            return;
        }

        try {
            // The Cycle migrator opens its own connection, tokenizes every migration
            // file and queries the migrations table: ~35ms on every request. Cache it
            // against the file list; HandlesMigrations drops the key on run/rollback.
            $files = [
                ...( @scandir(path(CoreMigrations::DIR)) ?: [] ),
                ...( @scandir(path(CoreMigrations::SITE_DIR)) ?: [] ),
            ];
            $fingerprint = md5(implode("\n", $files));
            $cached = cache()->get(CacheKeys::pendingMigrations());

            if (is_array($cached) && ( $cached['fp'] ?? null ) === $fingerprint) {
                $pending = (array) $cached['pending'];
            } else {
                $pending = $conn->getPendingMigrations();
                cache()->set(CacheKeys::pendingMigrations(), ['fp' => $fingerprint, 'pending' => $pending], 3600);
            }
        } catch (Throwable $e) {
            logs('database')->debug('Pending-migrations guard skipped: ' . $e->getMessage());

            return;
        }

        if ($pending === []) {
            return;
        }

        $list = implode(', ', $pending);

        if ($mode === 'fail') {
            throw new \RuntimeException(
                'Unapplied database migrations detected: '
                . $list
                . '. Apply them before booting or set database.migrations_guard=warn.',
            );
        }

        logs('database')->warning('Unapplied database migrations detected: ' . $list);
    }
}
