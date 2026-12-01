<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Roles\Support;

use Cycle\Database\Injection\Expression;
use Flute\Core\Authorization\Actor;
use Flute\Core\Authorization\Policies\RolePolicy;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Events\UserRolesChangedEvent;
use Flute\Core\Support\UserData;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Where a new role goes. Rank is strict, so a role must never share one: it is placed by moving every role
 * from its rank up one higher, which keeps their order.
 */
final class RoleRanks
{
    /**
     * The rank a new role takes, freed for it: `$rank` when given, else the default place. Call it inside the
     * transaction that saves the role, and `UserData::changedAll()` after the commit (every holder of a moved role
     * has a new rank). Ranks are read only after {@see self::lock()}, so two creators never take one rank.
     */
    public static function place(?int $rank = null): int
    {
        self::lock();
        $rank ??= self::forNewRole();
        db()->update('roles', ['priority' => new Expression('priority + 1')], ['priority' => ['>=' => $rank]])->run();

        return $rank;
    }

    /**
     * Puts an existing role at `$rank`, moving every other role from that rank up one higher, in a transaction of its
     * own; holders of the moved roles get their new ranks after it commits.
     */
    public static function move(int $roleId, int $rank): void
    {
        db()->transaction(static function () use ($roleId, $rank): void {
            self::lock();
            db()->update(
                'roles',
                ['priority' => new Expression('priority + 1')],
                [
                    'priority' => ['>=' => $rank],
                    'id' => ['!=' => $roleId],
                ],
            )->run();
            db()->update('roles', ['priority' => $rank], ['id' => $roleId])->run();
        });

        ( new RoleWriter() )->clearCaches();
        UserData::changedAll();
    }

    /**
     * How a write that an actor's rank allows changes ranks, roles or who holds them: in one transaction takes {@see self::lock()} (which reads
     * the signed-in actor again; a key reads its owner's rank on every check), reads `$targets` again, then asks
     * `$allowed`, then runs `$write`. A refusal throws {@see AccessDeniedHttpException} and writes nothing. After the
     * commit role caches and every account's data are renewed, and only then the role changes the write made are
     * announced; a write that throws announces none.
     *
     * @template T
     * @param list<Role|User> $targets the stored roles and accounts `$allowed` judges
     * @param callable(): bool $allowed
     * @param callable(): T $write
     * @return T
     */
    public static function write(array $targets, callable $allowed, callable $write): mixed
    {
        return UserRolesChangedEvent::after(static function () use ($targets, $allowed, $write): mixed {
            $result = db()->transaction(static function () use ($targets, $allowed, $write): mixed {
                self::lock();

                foreach ($targets as $target) {
                    if (!self::reread($target)) {
                        throw new AccessDeniedHttpException('The record changed meanwhile.');
                    }
                }

                if (!$allowed()) {
                    throw new AccessDeniedHttpException('Not authorized for this rank.');
                }

                return $write();
            });

            ( new RoleWriter() )->clearCaches();
            UserData::changedAll();

            return $result;
        });
    }

    /**
     * The request loaded the target before it had the lock, and the writer it waited for may have moved it: the rank
     * comes from the table. False when the row is gone, or the target has since got a permission the actor lacks.
     */
    private static function reread(Role|User $target): bool
    {
        if ($target instanceof User) {
            if (db()->select('id')->from('users')->where('id', $target->id)->count() === 0) {
                return false;
            }

            user()->rereadPriority($target->id);
            $loaded = array_map(static fn($held): string => (string) $held->name, $target->getPermissions());
            $stored = db()
                ->select('p.name')
                ->from('user_roles AS ur')
                ->innerJoin('role_permissions', 'rp')
                ->on('rp.role_id', 'ur.role_id')
                ->where('ur.user_id', $target->id);
        } else {
            $rank = db()->select('priority')->from('roles')->where('id', $target->id)->run()->fetchColumn();
            if ($rank === false) {
                return false;
            }

            $rank = (int) $rank;
            $target->priority = $rank;
            // Into the ORM's loaded state too: a later save must not send back a rank that has moved again by then.
            $node = orm()->getHeap()->get($target);
            if ($node !== null) {
                ( function () use ($rank): void {
                    $this->data['priority'] = $rank;
                    $this->updateRawData();
                } )->call($node);
            }

            $loaded = RolePolicy::permissionNames($target);
            $stored = db()->select('p.name')->from('role_permissions AS rp')->where('rp.role_id', $target->id);
        }

        $stored = array_column(
            $stored->innerJoin('permissions', 'p')->on('p.id', 'rp.permission_id')->fetchAll(),
            'name',
        );

        // A permission the target lost only made the loaded check stricter; one it gained has to be the actor's too.
        foreach (array_diff($stored, $loaded) as $gained) {
            if (!Actor::can((string) $gained)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Serialises every writer of ranks until its transaction ends. All rows are locked in id order, so writers queue
     * on the oldest role rather than deadlock, and each reads ranks only after the previous one committed. The signed-in
     * actor's own rank and permissions are read again here too: one that waited may have been demoted meanwhile.
     */
    public static function lock(): void
    {
        // ponytail: an empty roles table has no row to queue on; a lock row or an advisory lock if that ever matters.
        db()->select('id')->from('roles')->orderBy('id')->forUpdate()->run()->fetchAll();
        user()->refreshAuthority();
    }

    /**
     * Just above the default role, yet below the creator's own rank and below every `admin.boss` role,
     * so the creator can still manage it and it never reaches the owners.
     */
    private static function forNewRole(): int
    {
        $default = config('auth.default_role');
        $priority = $default
            ? (int) (
                db()
                    ->select('priority')
                    ->from('roles')
                    ->where('id', (int) $default)
                    ->run()
                    ->fetchColumn() ?: 0
            ) + 1
            : 1;

        $boss = db()
            ->select('r.priority')
            ->from('roles AS r')
            ->innerJoin('role_permissions', 'rp')
            ->on('rp.role_id', 'r.id')
            ->innerJoin('permissions', 'p')
            ->on('p.id', 'rp.permission_id')
            ->where('p.name', 'admin.boss')
            ->orderBy('r.priority')
            ->limit(1)
            ->run()
            ->fetchColumn();
        if ($boss !== false && $boss !== null) {
            $priority = min($priority, (int) $boss);
        }

        $rank = Actor::can('admin.boss') ? null : Actor::rank();
        if ($rank !== null) {
            $priority = min($priority, $rank);
        }

        return max(0, $priority);
    }
}
