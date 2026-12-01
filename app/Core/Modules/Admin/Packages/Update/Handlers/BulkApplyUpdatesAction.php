<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Update\Handlers;

use Flute\Admin\Packages\Update\Pages\UpdateCenterPage;
use Flute\Admin\Packages\Update\Support\CoreUpdate;
use Flute\Admin\Packages\Update\Support\UpdateAuditor;
use Flute\Admin\Packages\Update\Support\UpdateProgress;
use Flute\Admin\Packages\Update\Support\UpdateRunner;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\ModulesManager\ModuleInstallRunner;
use Flute\Core\Platform\Storage\PlatformInstallationStore;
use Flute\Core\Update\Package\PackageRuntime;

/**
 * Bulk-applies the selected update targets; each is independent, so one failure never fails the batch.
 */
final class BulkApplyUpdatesAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $ids = $ctx->input('selected', []);
        if (!is_array($ids) || $ids === []) {
            return ActionResult::make()->toast(__('def.no_selected'), 'info');
        }

        if (UpdateProgress::active() || ( new CoreUpdate() )->busy()) {
            return ActionResult::make()->toast(__('admin-update.update_in_progress'), 'error');
        }

        $runner = new UpdateRunner();
        $auditor = new UpdateAuditor();
        $done = 0;
        $failed = 0;
        $preparing = 0;
        $activated = app(PlatformInstallationStore::class)->isActivated();

        foreach ($ids as $raw) {
            [$type, $id] = $this->decode((string) $raw);
            if ($type === null) {
                $failed++;
                continue;
            }

            // Installed one per poll of the page: the whole list in this request would outlast the proxy's patience.
            if ($type === 'module' && $activated && count($ids) > 1 && !$this->busy((string) $id)) {
                $auditor->requested($type, $id);
                ModuleInstallRunner::prepare((string) $id, 0, [
                    'slug' => $id,
                    'version' => null,
                    'update_only' => true,
                    'queued' => true,
                    'runtime' => PackageRuntime::current()->forQueue(),
                ]);
                $preparing++;
                continue;
            }

            $result = $runner->applyOne($type, $id, null);
            if (isset($result['retry_after'])) {
                $preparing++;
            } elseif ($result['ok']) {
                $auditor->completed($type, $id, true);
                $done++;
            } else {
                $auditor->completed($type, $id, false, ['message' => $result['message'] ?? null]);
                $failed++;
            }
        }

        if ($preparing > 0 && $done === 0 && $failed === 0) {
            $message = __('admin-marketplace.state.preparing') . ' (' . $preparing . ')';
        } else {
            $message = sprintf(
                '%s: %d (%d %s)',
                __('admin-update.update_all_complete'),
                $done,
                $failed,
                __('admin-update.update_failed'),
            );
            $message .= $preparing > 0 ? ' ' . __('admin-marketplace.state.preparing') . ' (' . $preparing . ')' : '';
        }

        return ActionResult::make()
            ->toast($message, $done > 0 ? 'success' : ( $preparing > 0 ? 'info' : 'error' ))
            ->reload(UpdateCenterPage::PANEL)
            ->withDedicatedAudit();
    }

    private function busy(string $slug): bool
    {
        return ModuleInstallRunner::isBusy(ModuleInstallRunner::state($slug)['state']);
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function decode(string $token): array
    {
        if (str_starts_with($token, 'module:')) {
            return ['module', substr($token, 7)];
        }

        if (str_starts_with($token, 'theme:')) {
            return ['theme', substr($token, 6)];
        }

        return [null, null];
    }
}
