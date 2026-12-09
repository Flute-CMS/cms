<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Tables;

use Flute\Admin\Packages\Server\Support\ServerGames;
use Flute\Admin\UI\Table\Filter;
use Flute\Core\Database\Entities\Server;

/**
 * Servers list toolbar filters; keys must match the table allow-list and the ServerListQuery mapping.
 */
final class ServerFilters
{
    /**
     * @return list<Filter>
     */
    public static function filters(): array
    {
        $modOptions = [];
        foreach (Server::findAll() as $server) {
            if (!isset($modOptions[$server->mod])) {
                $modOptions[$server->mod] = ServerGames::name($server->mod);
            }
        }

        return [
            Filter::choices('status', __('admin-server.status.filter'), [
                'active' => (string) __('admin-server.status.active'),
                'inactive' => (string) __('admin-server.status.inactive'),
            ]),
            Filter::choices('mod', __('admin-server.fields.mod.label'), $modOptions),
        ];
    }
}
