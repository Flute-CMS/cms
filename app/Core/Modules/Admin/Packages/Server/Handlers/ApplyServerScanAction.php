<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Handlers;

use Flute\Admin\Packages\Server\Integrations\ServerScanService;
use Flute\Admin\Packages\Server\Pages\ServerViewPage;
use Flute\Admin\Packages\Server\Support\ServerAuditor;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\Server;

final class ApplyServerScanAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $server = $id > 0 ? Server::findByPK($id) : null;

        if ($server === null) {
            return ActionResult::make()->toast(__('admin-server.messages.server_not_found'), 'error');
        }

        $selected = array_values(array_map('strval', array_filter((array) $ctx->input('selected', []), 'is_scalar')));

        if ($selected === []) {
            return ActionResult::make()->toast(__('admin-server.import.errors.nothing_selected'), 'error');
        }

        $service = app(ServerScanService::class);

        if ($service->cached($server->id) === null) {
            return ActionResult::make()->toast(__('admin-server.scan.errors.expired'), 'error');
        }

        $result = $service->apply($server, $selected);

        ( new ServerAuditor() )->saved($server, 'admin.server.scan_applied');

        $parts = [];
        if ($result['applied'] > 0 || $result['link'] === null && !$result['rcon']) {
            $parts[] = __('admin-server.scan.applied', ['%count%' => $result['applied']]);
        }
        if ($result['skipped'] > 0) {
            $parts[] = __('admin-server.scan.skipped_existing', ['%count%' => $result['skipped']]);
        }
        if ($result['link'] !== null) {
            $parts[] = __('admin-server.scan.link_' . $result['link']);
        }
        if ($result['rcon']) {
            $parts[] = __('admin-server.scan.rcon_filled');
        }
        $ok = $result['applied'] > 0 || $result['link'] === 'sent' || $result['rcon'];

        return ActionResult::make()
            ->toast(implode(' ', $parts), $ok ? 'success' : 'warning')
            ->event('flute:surface.refresh')
            ->reload(ServerViewPage::PLUGINS_ID)
            ->withDedicatedAudit();
    }
}
