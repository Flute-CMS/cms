<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Update\Support;

use Flute\Core\ModulesManager\ModuleInstallRunner;
use Flute\Core\Platform\Update\PlatformUpdaterService;
use Flute\Core\Theme\ThemeCacheKeys;
use Flute\Core\Update\MaintenanceWindow;
use Flute\Core\Update\Package\PackageRuntime;
use Throwable;

/** Guarded entry point for download + apply + cache-bust; enforces mutual exclusion via UpdateLock. */
final class UpdateRunner
{
    public function __construct(
        private readonly UpdateLock $lock = new UpdateLock(),
    ) {
    }

    /**
     * Apply a single module or theme update. The engine updates through the journaled runner, never here.
     *
     * @return array{ok: bool, message: string, retry_after?: int, help_url?: string}
     */
    public function applyOne(string $type, ?string $id, ?string $version, ?PackageRuntime $runtime = null): array
    {
        $target = $type . ':' . $id;
        $result = $this->run($type, $id, $version, $runtime ?? PackageRuntime::current());
        if (isset($result['retry_after'])) {
            UpdateProgress::step($target, 'download');
        } else {
            UpdateProgress::finish($target, $result['ok'], $result['ok'] ? null : $result['message']);
        }

        return $result;
    }

    /**
     * @param list<array<string, mixed>> $rows of UpdateListQuery; the engine's row is left to the journaled runner
     * @return array<string, array{ok: bool, message: string, retry_after?: int, help_url?: string}> by target
     */
    public function applyAvailable(array $rows): array
    {
        $results = [];
        foreach ($rows as $row) {
            if (in_array($row['type'], ['module', 'theme'], true) && empty($row['updates_blocked'])) {
                $results[$row['id']] = $this->applyOne($row['type'], $row['targetId'], $row['available'] ?: null);
            }
        }

        return $results;
    }

    /**
     * @return array{ok: bool, message: string, retry_after?: int, help_url?: string}
     */
    private function run(string $type, ?string $id, ?string $version, PackageRuntime $runtime): array
    {
        MaintenanceWindow::liftLimits();

        if (( new CoreUpdate() )->busy() || !$this->lock->acquire()) {
            return ['ok' => false, 'message' => __('admin-update.update_in_progress')];
        }

        try {
            if ($type === 'module' && $id !== null) {
                $run = ModuleInstallRunner::state($id);
                if (ModuleInstallRunner::isBusy($run['state'])) {
                    return [
                        'ok' => false,
                        'message' => __('admin-marketplace.state.preparing'),
                        'retry_after' => $run['retry_after'] ?? 3,
                    ];
                }
            }
            $result = app(PlatformUpdaterService::class)->update((string) $id, $type, $version, $runtime);

            if ($type === 'theme' && $result['ok']) {
                ThemeCacheKeys::flushAll();
            }

            if ($type === 'module' && $id !== null && is_int($result['retry_after'] ?? null)) {
                ModuleInstallRunner::prepare($id, $result['retry_after'], [
                    'slug' => $id,
                    'version' => $version,
                    'update_only' => true,
                    'queued' => true,
                    'runtime' => $runtime->forQueue(),
                ]);
            } elseif ($type === 'module' && $id !== null && isset($result['help_url'])) {
                ModuleInstallRunner::mark($id, ModuleInstallRunner::FAILED, $result['message'], $result['help_url']);
            }

            return $result;
        } catch (Throwable $e) {
            logs()->error('Update error: ' . $e->getMessage());

            return ['ok' => false, 'message' => __('admin-update.update_error', ['message' => $e->getMessage()])];
        } finally {
            $this->lock->release();
        }
    }
}
