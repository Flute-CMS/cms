<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Handlers;

use Flute\Core\Database\Entities\Server;

final class BulkDisableServersAction extends AbstractBulkServerAction
{
    protected function ability(): string
    {
        return 'servers.update';
    }

    protected function apply(Server $server): void
    {
        $server->enabled = false;
        $server->save();
    }

    protected function summary(array $counts): string
    {
        return __('admin-server.messages.servers_disabled');
    }

    protected function toastType(int $done): string
    {
        return $done > 0 ? 'warning' : 'info';
    }

    protected function auditAction(): string
    {
        return 'admin.server.disabled';
    }
}
