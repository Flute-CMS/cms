<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Handlers;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\ServerGroup;

/**
 * Moves a group one place up or down by renumbering all positions, so legacy rows (all 0) settle too.
 */
final class ReorderServerGroupAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $groups = self::ordered();
        $index = array_search($id, array_map(static fn(ServerGroup $g): int => $g->id, $groups), true);

        if ($index === false) {
            return ActionResult::make()->toast(__('admin-server.messages.server_not_found'), 'error');
        }

        $swap = $ctx->input('dir') === 'up' ? $index - 1 : $index + 1;
        if (isset($groups[$swap])) {
            [$groups[$index], $groups[$swap]] = [$groups[$swap], $groups[$index]];
        }

        foreach ($groups as $position => $group) {
            if ($group->position !== $position) {
                $group->position = $position;
                $group->saveOrFail();
            }
        }

        return ActionResult::make()->toast(__('admin-server.groups.reordered'), 'success')->reload('servers-table');
    }

    /** @return list<ServerGroup> in display order */
    public static function ordered(): array
    {
        return array_values(rep(ServerGroup::class)->select()->orderBy('position')->orderBy('name')->fetchAll());
    }
}
