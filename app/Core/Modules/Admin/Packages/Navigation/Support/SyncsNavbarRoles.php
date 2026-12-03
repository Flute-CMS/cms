<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Navigation\Support;

use Flute\Core\Database\Entities\NavbarItem;
use Flute\Core\Database\Entities\Role;

/**
 * Replaces an item's gating roles with the posted ones the actor may grant (priority ceiling, or admin.boss).
 * An item already gated by a role above the ceiling keeps its roles untouched: roles are OR-ed,
 * so adding any role would widen an audience the actor cannot manage.
 */
trait SyncsNavbarRoles
{
    protected function syncNavbarRoles(NavbarItem $item, mixed $raw): void
    {
        $isBoss = user()->can('admin.boss');
        $ceiling = user()->getHighestPriority();

        if (!$isBoss) {
            foreach ($item->roles as $role) {
                if ($role->priority > $ceiling) {
                    return;
                }
            }
        }

        $item->clearRoles();

        $ids = [];
        foreach (is_array($raw) ? $raw : [$raw] as $value) { // @mago-expect analysis:mixed-assignment — request input is untyped
            if (is_numeric($value) && (int) $value > 0) {
                $ids[] = (int) $value;
            }
        }

        if ($ids === []) {
            return;
        }

        // ponytail: walks every role; a site has a handful, not thousands.
        foreach (Role::findAll() as $role) {
            if (in_array($role->id, $ids, true) && ( $isBoss || $role->priority <= $ceiling )) {
                $item->addRole($role);
            }
        }
    }

    /**
     * Whether a move leaves an ancestor gated above the actor's ceiling: a hidden parent hides its children,
     * so the item would show to more people than the actor may manage. Moves inside that subtree stay allowed.
     *
     * @param list<int> $to ids of the new ancestors
     */
    protected function widensNavbarAudience(?NavbarItem $from, array $to): bool
    {
        if (user()->can('admin.boss')) {
            return false;
        }

        $ceiling = user()->getHighestPriority();

        for ($node = $from, $depth = 0; $node !== null && $depth < 64; $node = $node->parent, $depth++) {
            if (in_array($node->id, $to, true)) {
                continue;
            }

            foreach ($node->roles as $role) {
                if ($role->priority > $ceiling) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return list<int> */
    protected static function navbarChain(?NavbarItem $item): array
    {
        $ids = [];

        for ($node = $item, $depth = 0; $node !== null && $depth < 64; $node = $node->parent, $depth++) {
            $ids[] = $node->id;
        }

        return $ids;
    }
}
