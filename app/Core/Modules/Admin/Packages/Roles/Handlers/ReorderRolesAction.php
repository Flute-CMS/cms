<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Roles\Handlers;

use Cycle\Database\Injection\Parameter;
use Flute\Admin\Packages\Roles\Support\RoleAuditRecorder;
use Flute\Admin\Packages\Roles\Support\RoleRanks;
use Flute\Admin\Packages\Roles\Support\RoleWriter;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\Role;

/**
 * Escalation-safe: only roles RolePolicy::reorder allows move (below the actor's rank, every permission held; `admin.boss` bypasses).
 * Priorities are re-dealt among the involved roles, never above the highest one present; ids the actor may not manage are dropped.
 */
final class ReorderRolesAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $order = $this->intIds($ctx->input('order', []));
        if ($order === []) {
            return ActionResult::make()->toast(__('admin-roles.messages.nothing_selected'), 'error');
        }

        $moved = db()->transaction(fn(): ActionResult|array => $this->reorder($order));
        if ($moved instanceof ActionResult) {
            return $moved;
        }

        ( new RoleAuditRecorder() )->record(
            null,
            'authz.roles_reordered',
            [
                'order' => $moved,
            ],
            0,
        );

        ( new RoleWriter() )->clearCaches();

        \Flute\Core\Support\UserData::changedAll();

        return ActionResult::make()->toast(__('admin-roles.messages.reordered'), 'success')->withDedicatedAudit();
    }

    /**
     * Under the rank lock, with ranks read from the table: a role created meanwhile may have moved them.
     *
     * @param list<int> $order
     * @return ActionResult|list<int> the ids moved, in their new order
     */
    private function reorder(array $order): ActionResult|array
    {
        RoleRanks::lock();

        $authorization = app(AdminAuthorization::class);
        $roles = rep(Role::class)->select()->where('id', 'IN', new Parameter($order))->fetchAll();
        $ranks = array_map('intval', array_column(
            db()->select('id', 'priority')->from('roles')->where('id', 'IN', new Parameter($order))->fetchAll(),
            'priority',
            'id',
        ));

        $byId = [];
        foreach ($roles as $role) {
            $role->priority = $ranks[$role->id] ?? $role->priority;
            if ($authorization->allowsRecord($role, 'roles.reorder', null)) {
                $byId[$role->id] = $role;
            }
        }

        $ordered = [];
        foreach ($order as $id) {
            if (isset($byId[$id])) {
                $ordered[] = $byId[$id];
                unset($byId[$id]);
            }
        }

        if (count($ordered) < 2) {
            return ActionResult::make()->toast(__('admin-roles.messages.invalid_sort'), 'error');
        }

        $slots = array_map(static fn(Role $r): int => (int) $r->priority, $ordered);
        rsort($slots);

        $slots = self::distinct($slots);

        foreach ($ordered as $index => $role) {
            $role->priority = $slots[$index];
            $role->save();
        }

        return array_map(static fn(Role $r): int => $r->id, $ordered);
    }

    /**
     * Ties (new roles start at 0) would not stick on drag: lift them upward, or push down from the top if that passes the highest slot.
     *
     * @param list<int> $slots descending
     *
     * @return list<int>
     */
    public static function distinct(array $slots): array
    {
        $n = count($slots);
        if ($n < 2 || count(array_unique($slots)) === $n) {
            return $slots;
        }

        $up = $slots;
        for ($i = $n - 2; $i >= 0; $i--) {
            $up[$i] = max($up[$i], $up[$i + 1] + 1);
        }
        if ($up[0] <= $slots[0]) {
            return array_values($up);
        }

        $down = $slots;
        for ($i = 1; $i < $n; $i++) {
            $down[$i] = min($down[$i], $down[$i - 1] - 1);
        }

        return array_values($down);
    }

    /**
     * @return list<int>
     */
    private function intIds(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $ids = [];
        foreach ($value as $raw) {
            if (!is_scalar($raw)) {
                continue;
            }
            $id = (int) $raw;
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }
}
