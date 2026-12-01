<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Players\Tables;

use Flute\Admin\UI\Table\Filter;
use Flute\Core\Database\Entities\Role;

/**
 * Toolbar filters for the players directory. Keys must match the table's filter
 * allow-list and the {@see \Flute\Admin\Packages\Players\Queries\PlayerListQuery}
 * mapping.
 */
final class PlayerFilters
{
    /**
     * @return list<Filter>
     */
    public static function filters(): array
    {
        $roles = [];
        foreach (Role::findAll() as $role) {
            $roles[(string) $role->id] = (string) $role->name;
        }

        // Saved views are the list tabs; these filters only narrow inside a view.
        return [
            Filter::make('status', __('admin-players.directory.status.email'))->options([
                'unverified' => __('admin-players.directory.status.email_unconfirmed'),
            ]),
            Filter::choices('role', __('admin-players.roles'), $roles)->remote('roles'),
            Filter::period('period', ['7d', '30d', '90d', '365d']),
        ];
    }
}
