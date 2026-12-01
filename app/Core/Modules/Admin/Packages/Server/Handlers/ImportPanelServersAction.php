<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Handlers;

use Flute\Admin\Packages\Server\Integrations\ServerScanService;
use Flute\Admin\Packages\Server\Support\PanelMatch;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\PanelConnection;
use Flute\Core\Database\Entities\Server;

/**
 * Links checked panel servers that match a site server (moved if another panel had them); the rest are created.
 */
final class ImportPanelServersAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $token = (string) $ctx->input('token');
        $cacheKey = 'admin.server.panel_import.' . $token;
        $stash = $token !== '' ? cache()->get($cacheKey) : null;

        if (!is_array($stash) || !is_array($stash['servers'] ?? null)) {
            return ActionResult::make()->toast(__('admin-server.import.errors.expired'), 'error');
        }

        $selected = array_values(array_map('strval', array_filter((array) $ctx->input('selected', []), 'is_scalar')));

        if ($selected === []) {
            return ActionResult::make()->toast(__('admin-server.import.errors.nothing_selected'), 'error');
        }

        $connectionId = isset($stash['connection_id']) && (int) $stash['connection_id'] > 0
            ? (int) $stash['connection_id']
            : null;
        $matches = PanelMatch::match(
            array_values(array_filter($stash['servers'], 'is_array')),
            $connectionId,
            Server::findAll(),
        );
        $globalMod = trim((string) $ctx->input('mod'));

        $picked = [];
        foreach ($stash['servers'] as $panelServer) {
            if (is_array($panelServer) && in_array((string) ( $panelServer['external_id'] ?? '' ), $selected, true)) {
                $picked[] = $panelServer;
            }
        }

        foreach ($picked as $panelServer) {
            $isNew = !isset($matches[(string) $panelServer['external_id']]);
            if ($isNew && trim((string) ( $panelServer['game'] ?? '' )) === '' && $globalMod === '') {
                return ActionResult::make()->validationErrors([
                    'mod' => __('admin-server.import.errors.mod_required'),
                ]);
            }
        }

        $imported = 0;
        $linked = 0;
        $importedIds = [];

        foreach ($picked as $panelServer) {
            $ip = trim((string) ( $panelServer['ip'] ?? '' ));
            $port = (int) ( $panelServer['port'] ?? 0 );
            $identifier = ( $panelServer['identifier'] ?? '' ) !== ''
                ? mb_substr((string) $panelServer['identifier'], 0, 64)
                : null;
            $known = $matches[(string) $panelServer['external_id']] ?? null;

            // Already on the site: link it (or move it from another panel), never duplicate.
            if ($known !== null) {
                if ($connectionId !== null && $identifier !== null) {
                    $known->panel_connection_id = $connectionId;
                    $known->panel_identifier = $identifier;
                    $known->save();
                    $importedIds[] = $known->id;
                    $linked++;
                }

                continue;
            }

            if ($ip === '' || $port <= 0) {
                continue;
            }

            $server = new Server();
            $server->name = mb_substr((string) $panelServer['name'], 0, 255);
            $server->ip = $ip;
            $server->port = $port;
            $server->mod = trim((string) ( $panelServer['game'] ?? '' )) !== ''
                ? trim((string) $panelServer['game'])
                : $globalMod;
            $server->enabled = empty($panelServer['suspended']);
            $server->panel_connection_id = $connectionId;
            $server->panel_identifier = $identifier;
            $server->save();

            $imported++;

            if ($server->panel_identifier !== null && $connectionId !== null) {
                $importedIds[] = $server->id;
            }
        }

        cache()->delete($cacheKey);

        $message = __('admin-server.import.done', ['%count%' => $imported]);

        $importedIds = array_values(array_unique($importedIds));

        $panel = $connectionId !== null ? PanelConnection::findByPK($connectionId) : null;

        if ($importedIds !== [] && $panel !== null && ServerScanService::supports($panel)) {
            return ActionResult::make()->location((string) url(
                '/admin/servers/import?step=scan&ids='
                . implode(',', $importedIds)
                . '&done='
                . $imported
                . '&linked='
                . $linked,
            ));
        }

        return ActionResult::make()
            ->toast($message, $imported > 0 ? 'success' : 'warning')
            ->location((string) url('/admin/servers'));
    }
}
