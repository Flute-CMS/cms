<?php

declare(strict_types = 1);

namespace Flute\Core\Platform\Jobs;

use Flute\Core\Platform\Services\InstallationGrantService;
use Flute\Core\Platform\Services\PlatformSyncService;
use Flute\Core\Queue\Contracts\JobInterface;

final class SyncPlatformJob implements JobInterface
{
    public function handle(array $payload): void
    {
        try {
            app(PlatformSyncService::class)->sync(force: true);
            app(InstallationGrantService::class)->refreshIfDue();
            RefreshEncryptedModulesJob::queueIfStale();
        } catch (\Throwable $e) {
            logs('platform')->warning('Platform sync after ping failed: ' . $e->getMessage());
        }
    }
}
