<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Support;

use Cycle\Database\Injection\Parameter;
use Cycle\ORM\Reference\ReferenceInterface;
use Flute\Core\Database\Entities\User;
use Throwable;

/**
 * Users already hydrated in this request; batching their per-user lookups turns a query per name into one per list.
 *
 * loadRoles() re-selects heap users and Cycle rehydrates them from the rows, so a list-loaded user with unsaved edits
 * would lose them. The current user is never in that state: its roles come with the session.
 */
final class LoadedUsers
{
    /** @return list<int> */
    public static function ids(): array
    {
        $ids = [];
        foreach (self::all() as $user) {
            $ids[] = (int) $user->id;
        }

        return $ids;
    }

    /** Loads `roles` of every heap user still holding a lazy reference, when `$user` is one of them. */
    public static function loadRoles(User $user): void
    {
        if (!self::rolesPending($user)) {
            return;
        }

        $ids = [];
        foreach (self::all() as $loaded) {
            if (self::rolesPending($loaded)) {
                $ids[] = (int) $loaded->id;
            }
        }

        try {
            User::query()->where('id', 'IN', new Parameter($ids))->load('roles')->fetchAll();
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — the lazy reference stays and resolves per user, as before.
        }
    }

    /** @return iterable<User> */
    private static function all(): iterable
    {
        if (!function_exists('orm')) {
            return [];
        }

        $users = [];
        try {
            $heap = orm()->getHeap();
            if (!$heap instanceof \IteratorAggregate) {
                return [];
            }
            foreach ($heap as $entity) {
                if ($entity instanceof User && isset($entity->id)) {
                    $users[] = $entity;
                }
            }
        } catch (Throwable) {
            return [];
        }

        return $users;
    }

    private static function rolesPending(User $user): bool
    {
        if (!isset($user->id) || !function_exists('orm')) {
            return false;
        }

        try {
            $node = orm()->getHeap()->get($user);
        } catch (Throwable) {
            return false;
        }

        return (
            $node !== null
            && $node->hasRelation('roles')
            && $node->getRelation('roles') instanceof ReferenceInterface
        );
    }
}
