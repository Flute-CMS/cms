<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Handlers;

use Flute\Admin\Packages\Server\Support\ServerAuditor;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\Server;
use Throwable;

/**
 * Shared base for bulk server actions: each selected id is authorized per record and skipped on deny.
 */
abstract class AbstractBulkServerAction
{
    abstract protected function ability(): string;

    abstract protected function apply(Server $server): void;

    /**
     * @param array{done: int, skipped: int} $counts
     */
    abstract protected function summary(array $counts): string;

    abstract protected function auditAction(): string;

    protected function auditBeforeApply(): bool
    {
        return false;
    }

    protected function toastType(int $done): string
    {
        return $done > 0 ? 'success' : 'info';
    }

    public function __invoke(PageContext $ctx): ActionResult
    {
        $ids = $ctx->input('selected', []);
        if (!is_array($ids) || $ids === []) {
            return ActionResult::make()->toast(__('admin-server.messages.nothing_selected'), 'info');
        }

        $auth = app(AdminAuthorization::class);
        $auditor = new ServerAuditor();
        $done = 0;
        $skipped = 0;

        foreach ($ids as $raw) {
            $id = (int) $raw;
            if ($id <= 0) {
                $skipped++;
                continue;
            }

            $server = Server::findByPK($id);
            if ($server === null) {
                $skipped++;
                continue;
            }

            try {
                $auth->authorizeRecord($server, $this->ability(), 'admin.servers');
            } catch (Throwable) {
                $skipped++;
                continue;
            }

            try {
                if ($this->auditBeforeApply()) {
                    $auditor->saved($server, $this->auditAction());
                }

                $this->apply($server);

                if (!$this->auditBeforeApply()) {
                    $auditor->saved($server, $this->auditAction());
                }

                $done++;
            } catch (Throwable) {
                $skipped++;
            }
        }

        return ActionResult::make()
            ->toast($this->summary(['done' => $done, 'skipped' => $skipped]), $this->toastType($done))
            ->reload('servers-table')
            ->withDedicatedAudit();
    }
}
