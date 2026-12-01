<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Update\Handlers;

use Flute\Admin\Packages\Update\Pages\UpdateCenterPage;
use Flute\Admin\Packages\Update\Queries\UpdateListQuery;
use Flute\Admin\Packages\Update\Support\CoreUpdate;
use Flute\Admin\Packages\Update\Support\UpdateAuditor;
use Flute\Admin\Packages\Update\Support\UpdateLock;
use Flute\Admin\Packages\Update\Support\UpdateProgress;
use Flute\Admin\Packages\Update\Support\UpdateRunner;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Queue\Jobs\ApplyUpdateJob;
use Flute\Core\Queue\QueueService;
use Flute\Core\Update\Package\PackageRuntime;
use Flute\Core\Update\Services\UpdateService;
use Throwable;

/** Decodes the composite row token and queues {@see ApplyUpdateJob} (inline when no worker is alive), rejecting if an apply is already in flight. */
final class ApplyUpdateAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        [$type, $id] = $this->decode((string) $ctx->input('id'));

        if ($type === null) {
            return ActionResult::make()->toast(__('admin-update.no_updates'), 'error');
        }

        if (UpdateProgress::active() || ( new CoreUpdate() )->busy() || $this->isLocked()) {
            return ActionResult::make()->toast(__('admin-update.update_in_progress'), 'error');
        }

        $service = app(UpdateService::class);
        $service->setChannel((string) config('app.update_channel', 'stable'));
        $row = ( new UpdateListQuery($service) )->find((string) $ctx->input('id'));
        UpdateProgress::start((string) $ctx->input('id'), (string) ( $row['available'] ?? '' ));
        $payload = $id === null ? ['type' => $type] : ['type' => $type, 'id' => $id];
        $queue = app(QueueService::class);

        // No worker drains the queue: a queued apply would sit "queued" until its TTL, so it runs here.
        if (!$queue->workerAlive()) {
            $auditor = new UpdateAuditor();
            $auditor->requested($type, $id);
            $outcome = ( new UpdateRunner() )->applyOne($type, $id, null);
            if (isset($outcome['retry_after'])) {
                return $this->respond($ctx, ActionResult::make()->toast($outcome['message'], 'info'));
            }
            $auditor->completed($type, $id, $outcome['ok'], ['message' => $outcome['message']]);
            if (isset($outcome['help_url'])) {
                return $this->respond($ctx, ActionResult::make()->toastWithAction(
                    $outcome['message'],
                    __('admin-marketplace.ioncube.install_guide'),
                    $outcome['help_url'],
                    'error',
                ));
            }

            return $this->respond($ctx, ActionResult::make()->toast(
                $outcome['message'],
                $outcome['ok'] ? 'success' : 'error',
            ));
        }

        try {
            $queue->push(ApplyUpdateJob::class, $payload + ['runtime' => PackageRuntime::current()->forQueue()]);
        } catch (Throwable $e) {
            // A record left "queued" would refuse every apply until its TTL runs out.
            UpdateProgress::clear();
            logs()->error('Update enqueue failed: ' . $e->getMessage(), ['exception' => $e]);

            return ActionResult::make()->toast(__('admin-update.update_failed'), 'error');
        }
        ( new UpdateAuditor() )->requested($type, $id);

        return $this->respond($ctx, ActionResult::make()->toast(__('admin-update.update_started'), 'success'));
    }

    private function respond(PageContext $ctx, ActionResult $result): ActionResult
    {
        // From the release-notes page, go back to the center, where the progress shows.
        $result = $ctx->routeParam('id') !== null
            ? $result->location((string) url('/admin/update'))
            : $result->reload(UpdateCenterPage::PANEL);

        return $result->withDedicatedAudit();
    }

    private function isLocked(): bool
    {
        $lock = new UpdateLock();
        if (!$lock->acquire()) {
            return true;
        }

        $lock->release();

        return false;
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
