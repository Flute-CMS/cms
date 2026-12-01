<?php

declare(strict_types = 1);

namespace Flute\Core\SystemHealth;

use Flute\Core\SystemHealth\Checks\PendingMigrationsCheck;
use Flute\Core\SystemHealth\Checks\PermissionRowsCheck;
use Flute\Core\SystemHealth\Checks\RequiredTablesCheck;
use Flute\Core\SystemHealth\Checks\Utf8mb4Check;

/**
 * Read-only health checks: they inspect and log, never mutate schema or data; migrations and db:seed do that.
 */
class SystemHealthCheck
{
    protected const SYSTEM_CACHE_KEY = 'flute.system_health';

    /**
     * Bump this version whenever the check list changes. This invalidates the
     * cache and forces a re-run on the next request.
     */
    protected const SYSTEM_VERSION = 10;

    /** @var list<class-string> */
    protected array $systemServices = [
        PendingMigrationsCheck::class,
        RequiredTablesCheck::class,
        Utf8mb4Check::class,
        PermissionRowsCheck::class,
    ];

    public function run(bool $force = false): void
    {
        if (!$this->isAllowed() && !$force) {
            return;
        }

        foreach ($this->systemServices as $service) {
            $check = app($service);
            if (method_exists($check, 'run')) {
                $check->run();
            }
        }

        $this->updateSystemCacheKey();
    }

    protected function isAllowed(): bool
    {
        try {
            return cache()->get(self::SYSTEM_CACHE_KEY) !== static::SYSTEM_VERSION;
        } catch (\Throwable) {
            return true;
        }
    }

    protected function updateSystemCacheKey(): void
    {
        try {
            cache()->set(self::SYSTEM_CACHE_KEY, static::SYSTEM_VERSION, 3600);
        } catch (\Throwable) {
            // Health checks already ran; cache write failure must not break requests.
            return;
        }
    }
}
