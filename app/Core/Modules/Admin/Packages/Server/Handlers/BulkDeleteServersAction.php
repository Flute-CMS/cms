<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Handlers;

use Flute\Core\Database\Entities\Server;

final class BulkDeleteServersAction extends AbstractBulkServerAction
{
    protected function ability(): string
    {
        return 'servers.delete';
    }

    protected function apply(Server $server): void
    {
        $server->delete();
    }

    protected function summary(array $counts): string
    {
        return __('admin-server.messages.servers_deleted');
    }

    protected function auditAction(): string
    {
        return 'admin.server.deleted';
    }

    protected function auditBeforeApply(): bool
    {
        return true;
    }
}
