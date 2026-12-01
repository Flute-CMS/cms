<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Roles\Listeners;

use Flute\Admin\Packages\Search\Events\AdminSearchEvent;
use Flute\Admin\Packages\Search\Services\AdminSearchResult;
use Flute\Admin\Packages\Search\Services\SearchMatch;
use Flute\Core\Database\Entities\Role;

class RoleSearchListener
{
    public static function handle(AdminSearchEvent $event): void
    {
        $term = trim($event->getValue());

        if (!$event->wants('roles') || mb_strlen($term, 'UTF-8') < 2 || !user()->can('admin.roles.view')) {
            return;
        }

        /** @var list<Role> $roles */
        $roles = Role::query()
            ->where('name', 'LIKE', '%' . addcslashes($term, '%_\\') . '%')
            ->orderBy('priority', 'DESC')
            ->limit(5)
            ->fetchAll();

        foreach ($roles as $role) {
            $event->add(( new AdminSearchResult(
                $role->name,
                (string) url('/admin/roles') . '?role=' . $role->id,
                'sl.linear.shield-check',
                __('search.category_roles'),
                max(SearchMatch::score($term, $role->name), 40),
            ) )->setGroup('roles'));
        }
    }
}
