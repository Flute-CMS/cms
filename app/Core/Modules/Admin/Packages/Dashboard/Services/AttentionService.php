<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Dashboard\Services;

use Flute\Admin\Packages\Update\AdminUpdatePackage;
use Flute\Core\Delivery\RuntimeAdvisor;
use Flute\Core\ModulesManager\ModuleLicence;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\SystemHealth\Checks\DomainCheck;
use Throwable;

class AttentionService
{
    protected array $items = [];

    public function getItems(): array
    {
        if (empty($this->items)) {
            $this->buildItems();
        }

        return $this->items;
    }

    public function hasItems(): bool
    {
        return count($this->getItems()) > 0;
    }

    protected function buildItems(): void
    {
        $this->items = [];

        // Things that hurt players right now first, housekeeping after.
        $this->checkErrors();
        $this->checkServers();
        $this->checkSiteDomain();
        $this->checkChargebacks();
        $this->checkPaymentEvents();
        $this->checkUpdates();
        $this->checkDebugMode();
        $this->checkTranslations();
        $this->checkCron();
        $this->checkPerformanceSettings();
        $this->checkDirectoryPermissions();
        $this->checkDiskSpace();
    }

    protected function checkErrors(): void
    {
        $count = \Flute\Admin\Packages\Diagnostics\DiagnosticsPackage::unresolvedCount();
        if ($count > 0) {
            $this->items[] = [
                'key' => 'errors',
                'type' => 'error',
                'icon' => 'sl.linear.bug',
                'count' => $count,
                'url' => url('/admin/diagnostics/errors'),
            ];
        }
    }

    protected function checkServers(): void
    {
        try {
            $servers = \Flute\Core\Database\Entities\Server::query()->where('enabled', true)->fetchAll();
            if ($servers === []) {
                return;
            }

            $snapshots = new \Flute\Admin\Packages\Server\Services\ServerStatusSnapshots();
            $snapshots->warm($servers);

            $offline = 0;
            foreach ($servers as $server) {
                // Must match the home servers block: no answer counts as offline.
                if (empty($snapshots->get($server->id)['online'])) {
                    $offline++;
                }
            }
        } catch (Throwable) {
            return;
        }

        if ($offline > 0) {
            $this->items[] = [
                'key' => 'servers_offline',
                'type' => 'warning',
                'icon' => 'sl.linear.server',
                'count' => $offline,
                'url' => url('/admin/servers'),
            ];
        }
    }

    protected function checkSiteDomain(): void
    {
        try {
            $domain = app(DomainCheck::class)->check()->details;
            $reason = $domain['reason'] ?? null;
            // The module licence banner already says it, next to the modules the domain turned off.
            $inBanner =
                $reason === 'mismatch'
                && app(ModuleLicence::class)->offDomain() !== null
                && app(ModuleManager::class)->getWithheld()->isNotEmpty();
        } catch (Throwable) {
            return;
        }

        if ($inBanner || $reason !== 'moved' && $reason !== 'mismatch') {
            return;
        }

        $this->items[] = [
            'key' => 'domain_' . $reason,
            'type' => 'warning',
            'icon' => 'sl.linear.global',
            'params' => [
                'domain' => (string) ( $domain['domain'] ?? '' ),
                'host' => (string) ( $domain['host'] ?? '' ),
                'date' => (string) ( $domain['date'] ?? '' ),
            ],
            'url' => url($reason === 'moved' ? '/admin/main-settings' : '/admin/diagnostics/environment'),
        ];
    }

    protected function checkChargebacks(): void
    {
        try {
            $count = \Flute\Core\Database\Entities\PaymentChargeback::query()->where('resolvedAt', null)->count();
        } catch (Throwable) {
            return;
        }

        if ($count > 0) {
            $this->items[] = [
                'key' => 'chargebacks',
                'type' => 'warning',
                'icon' => 'sl.linear.card',
                'count' => $count,
                'url' => url('/admin/payment/chargebacks'),
            ];
        }
    }

    protected function checkPaymentEvents(): void
    {
        try {
            $count = \Flute\Core\Database\Entities\PaymentWebhookEvent::query()
                ->where('state', \Flute\Core\Database\Entities\PaymentWebhookEvent::STATE_FAILED)
                ->where('receivedAt', '>=', new \DateTimeImmutable('-30 days'))
                ->count();
        } catch (Throwable) {
            return;
        }

        if ($count > 0) {
            $this->items[] = [
                'key' => 'payment_events',
                'type' => 'warning',
                'icon' => 'sl.linear.bell',
                'count' => $count,
                'url' => \Flute\Admin\Packages\Payment\Pages\WebhookEventListPage::url([
                    'state' => 'failed',
                    'period' => '30d',
                ]),
            ];
        }
    }

    protected function checkDiskSpace(): void
    {
        $free = \Flute\Core\Cache\DiskGuard::freeBytes();
        if ($free === null) {
            return;
        }

        $minFreeMb = max(64, (int) config('cache.min_free_mb', 500));
        $freeMb = (int) ( $free / 1048576 );

        if ($freeMb >= ( $minFreeMb * 4 )) {
            return;
        }

        $this->items[] = [
            'key' => 'disk',
            'type' => $freeMb < $minFreeMb ? 'error' : 'warning',
            'icon' => 'sl.linear.server',
            'count' => $freeMb,
            'url' => url('/admin/about-system'),
        ];
    }

    protected function checkUpdates(): void
    {
        try {
            $count = AdminUpdatePackage::availableUpdatesCount();

            if ($count > 0) {
                $this->items[] = [
                    'key' => 'updates',
                    'type' => 'warning',
                    'icon' => 'sl.linear.refresh-circle',
                    'count' => $count,
                    'url' => url('/admin/update'),
                ];
            }
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — an unreachable update server shows no update notice.
        }
    }

    protected function checkTranslations(): void
    {
        try {
            $count = \Flute\Admin\Packages\Translations\Support\TranslationRows::untranslatedCount();
        } catch (Throwable) {
            return;
        }

        if ($count > 0) {
            $this->items[] = [
                'key' => 'translations',
                'type' => 'info',
                'icon' => 'sl.linear.translation',
                'count' => $count,
                'url' => url('/admin/translations'),
            ];
        }
    }

    protected function checkDebugMode(): void
    {
        if (config('app.debug') && !config('app.development_mode')) {
            $this->items[] = [
                'key' => 'debug',
                'type' => 'error',
                'icon' => 'sl.linear.bug',
                'url' => url('/admin/main-settings'),
            ];
        }
    }

    protected function checkCron(): void
    {
        if (!config('app.cron_mode')) {
            return;
        }

        if (app(\Flute\Core\Scheduler\TaskScheduler::class)->isCronStale()) {
            $this->items[] = [
                'key' => 'cron',
                'type' => 'warning',
                'icon' => 'sl.linear.stopwatch',
                'url' => url('/admin/diagnostics/scheduler'),
            ];
        }
    }

    protected function checkDirectoryPermissions(): void
    {
        // Walks every stampede lock file: once in five minutes, not on each visit of the dashboard.
        $problems = cache()->callback(
            'admin.attention.storage_permissions',
            static fn(): array => \Flute\Core\Support\StoragePermissionFixer::getPermissionProblems(BASE_PATH),
            300,
        );

        // A world-writable folder still works; the dashboard reports only the ones the site cannot write.
        $problems = array_filter($problems, static fn(string $code): bool => $code !== 'world_writable');

        if (!empty($problems)) {
            $this->items[] = [
                'key' => 'permissions',
                'type' => 'error',
                'icon' => 'sl.linear.folder-security',
                'count' => count($problems),
                'url' => url('/admin/about-system'),
            ];
        }
    }

    protected function checkPerformanceSettings(): void
    {
        if (config('app.development_mode')) {
            return;
        }

        // Notices (JIT, buffers) are listed in About the system only.
        $issues = [];
        foreach (RuntimeAdvisor::advise(RuntimeAdvisor::current()) as $finding) {
            if (in_array($finding['severity'], ['warning', 'danger'], true)) {
                $issues[] = $finding['key'];
            }
        }

        if (!empty($issues)) {
            $this->items[] = [
                'key' => 'performance',
                'type' => 'info',
                'icon' => 'sl.linear.bolt',
                'url' => url('/admin/about-system'),
                'count' => count($issues),
                'details' => $issues,
            ];
        }
    }
}
