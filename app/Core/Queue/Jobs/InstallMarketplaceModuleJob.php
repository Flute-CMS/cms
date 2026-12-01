<?php

declare(strict_types = 1);

namespace Flute\Core\Queue\Jobs;

use Flute\Admin\Packages\Update\Support\CoreUpdate;
use Flute\Admin\Packages\Update\Support\UpdateAuditor;
use Flute\Admin\Packages\Update\Support\UpdateLock;
use Flute\Admin\Packages\Update\Support\UpdateProgress;
use Flute\Core\ModulesManager\ModuleActions;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleInstallRunner;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\Platform\Update\PlatformUpdaterService;
use Flute\Core\Queue\Contracts\JobInterface;
use Flute\Core\Services\AuditLogService;
use Flute\Core\Update\Package\PackageRuntime;
use RuntimeException;
use Throwable;

/**
 * Marketplace module install or update, run off the request thread: the wire request must stay short.
 *
 * Payload is JSON-serialisable only; services are resolved here via app().
 */
final class InstallMarketplaceModuleJob implements JobInterface
{
    /** Seconds this job may legitimately run before its reservation counts as abandoned. */
    public const TIMEOUT = 3600;

    /**
     * The job reports its own outcome: a failure is marked at once with its reason and never handed back to the queue,
     * whose retry would show "installing" again for minutes. The admin retries from the card.
     */
    public function handle(array $payload): void
    {
        $lock = new UpdateLock();

        try {
            $this->install($payload, $lock);
        } catch (Throwable $e) {
            $slug = trim((string) ( $payload['slug'] ?? '' ));
            logs('modules')->error('Marketplace install failed: ' . $e->getMessage(), [
                'slug' => $slug,
                'exception' => $e,
            ]);
            if ($slug !== '' && ModuleInstallRunner::state($slug)['state'] !== ModuleInstallRunner::FAILED) {
                ModuleInstallRunner::mark($slug, ModuleInstallRunner::FAILED, self::reason($e));
            }
            if (( $payload['update_only'] ?? false ) === true) {
                UpdateProgress::finish('module:' . $slug, false, self::reason($e));
            }
        } finally {
            $lock->release();
        }
    }

    /** A message the code wrote for the admin, or a general line for a PHP error whose text is not for them. */
    private static function reason(Throwable $e): string
    {
        return $e instanceof \Error || $e->getMessage() === ''
            ? __('admin-marketplace.errors.unknown')
            : $e->getMessage();
    }

    /** @param array<string, mixed> $payload */
    private function install(array $payload, UpdateLock $lock = new UpdateLock()): void
    {
        $slug = trim((string) ( $payload['slug'] ?? '' ));
        if ($slug === '' || !preg_match('/^[A-Za-z0-9_.-]+$/', $slug)) {
            logs('modules')->error('Marketplace install: invalid slug payload', ['slug' => $slug]);

            return;
        }

        if (isset($payload['resume_at']) && !ModuleInstallRunner::resume($slug, (int) $payload['resume_at'])) {
            return;
        }
        unset($payload['resume_at']);

        if (( $payload['update_only'] ?? false ) === true && ( ( new CoreUpdate() )->busy() || !$lock->acquire() )) {
            if (ModuleInstallRunner::prepare($slug, 10, $payload)) {
                return;
            }

            throw new RuntimeException(__('admin-update.update_in_progress'));
        }

        ModuleInstallRunner::mark($slug, ModuleInstallRunner::RUNNING);

        $updater = app(PlatformUpdaterService::class);
        $runtime = PackageRuntime::fromQueue($payload['runtime'] ?? null);
        $version = is_string($payload['version'] ?? null) ? $payload['version'] : null;
        $updates = ( $payload['update_only'] ?? false ) || $this->onSite($slug);
        $result = $updates
            ? $updater->update($slug, 'module', $version, $runtime)
            : $updater->install($slug, 'module', $version, $runtime);
        if (is_int($result['retry_after'] ?? null)) {
            if (ModuleInstallRunner::prepare($slug, $result['retry_after'], $payload)) {
                return;
            }

            $result['message'] = __('admin-marketplace.messages.preparation_timeout');
        }

        if (( $result['ok'] ?? false ) === true) {
            if (!$updates && ( $payload['activate'] ?? true )) {
                $this->turnOn($slug);
            }
            ModuleInstallRunner::mark($slug, ModuleInstallRunner::DONE);
            $this->audit('marketplace.module_install.success', $slug, ['via' => 'platform']);
            logs('modules')->info("Marketplace module '{$slug}' installed via platform updater.");
        } else {
            ModuleInstallRunner::mark(
                $slug,
                ModuleInstallRunner::FAILED,
                (string) ( $result['message'] ?? '' ) ?: __('admin-marketplace.errors.unknown'),
                (string) ( $result['help_url'] ?? '' ),
            );
            $this->audit('marketplace.module_install.failure', $slug, [
                'via' => 'platform',
                'error' => (string) ( $result['message'] ?? '' ),
            ]);
            logs('modules')->error('Marketplace platform install failed: ' . (string) ( $result['message'] ?? '' ), [
                'slug' => $slug,
            ]);
        }

        if (( $payload['update_only'] ?? false ) === true) {
            $ok = ( $result['ok'] ?? false ) === true;
            UpdateProgress::finish('module:' . $slug, $ok, $result['message'] ?? null);
            ( new UpdateAuditor() )->completed(
                'module',
                $slug,
                $ok,
                $ok
                    ? []
                    : [
                        'message' => $result['message'] ?? null,
                    ],
            );
        }
    }

    /** The install itself stands when the module does not turn on: its card offers «Enable», which says why. */
    private function turnOn(string $slug): void
    {
        $manager = app(ModuleManager::class);

        try {
            $manager->refreshModules();
            $module = $this->find($slug);
            if ($module !== null && $module->status !== ModuleManager::ACTIVE) {
                ( new ModuleActions() )->activateModule($module, $manager);
                $manager->refreshModules();
            }
        } catch (Throwable $e) {
            logs('modules')->warning('Installed module was not turned on: ' . $e->getMessage(), ['slug' => $slug]);
        }
    }

    private function onSite(string $slug): bool
    {
        $module = $this->find($slug);

        return $module !== null && $module->status !== ModuleManager::NOTINSTALLED;
    }

    private function find(string $slug): ?ModuleInformation
    {
        foreach (app(ModuleManager::class)->getModules() as $module) {
            if (strcasecmp((string) $module->key, $slug) === 0) {
                return $module;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function audit(string $action, string $slug, array $payload): void
    {
        try {
            app(AuditLogService::class)->record($action, 'marketplace.module', $slug, $payload);
        } catch (Throwable $e) {
            logs()->warning($e);
        }
    }
}
