<?php

declare(strict_types = 1);

namespace Flute\Core\Services;

use Cycle\Database\Exception\StatementException\ConstrainException;
use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserCosmetic;
use Flute\Core\Database\Entities\UserRole;
use Flute\Core\Enums\CosmeticKind;
use Flute\Core\Enums\RoleChangeCause;
use Flute\Core\Events\GrantExpiredEvent;
use Flute\Core\Events\GrantExpiringEvent;
use Flute\Core\Events\UserRolesChangedEvent;
use Throwable;

/**
 * Time-limited grants — the core base for VIP, subscriptions and "role for 30
 * days" purchases. A role pivot row ({@see UserRole}) or a cosmetic ownership row
 * ({@see UserCosmetic}) may carry `expiresAt`; the `core.grants` scheduled task
 * ({@see processExpiries()}) warns {@see WARN_BEFORE} ahead once, then removes the
 * lapsed row and fires {@see GrantExpiringEvent} / {@see GrantExpiredEvent}.
 *
 * `$until`: a moment, a duration from now, or null for permanent.
 */
final class GrantService
{
    public const WARN_BEFORE = 'P3D';

    /** Per kind and minute: a role handed to everyone and ending at once runs out over a few ticks, not in one. */
    private const BATCH = 500;

    public function grantRole(User $user, Role $role, DateTimeInterface|DateInterval|null $until = null): UserRole
    {
        $row = UserRole::findOne(['user_id' => $user->id, 'role_id' => $role->id]);
        $isNew = !$row instanceof UserRole;

        if ($isNew) {
            $row = new UserRole();
            $row->user = $user;
            $row->role = $role;
        }

        $row->expiresAt = self::until($until);
        $row->warnedAt = null;

        try {
            $row->saveOrFail();
        } catch (Throwable $e) {
            // Another request granted the same role a moment earlier: the unique row is there now, so update it.
            $taken = $isNew && self::isConflict($e)
                ? UserRole::findOne(['user_id' => $user->id, 'role_id' => $role->id])
                : null;
            if ($taken === null) {
                throw $e;
            }

            return $this->grantRole($user, $role, $until);
        }

        $this->rolesChanged($user, added: $isNew ? [(int) $role->id] : []);

        return $row;
    }

    /** Renew: adds `$by` to max(now, current expiry). A permanent assignment stays permanent. */
    public function extendRole(User $user, Role $role, DateInterval $by): UserRole
    {
        $row = UserRole::findOne(['user_id' => $user->id, 'role_id' => $role->id]);

        if ($row instanceof UserRole && $row->expiresAt === null) {
            return $row;
        }

        return $this->grantRole($user, $role, self::extended($row?->expiresAt, $by));
    }

    public function revokeRole(User $user, Role $role): bool
    {
        $row = UserRole::findOne(['user_id' => $user->id, 'role_id' => $role->id]);

        if (!$row instanceof UserRole) {
            return false;
        }

        $row->delete();
        $this->rolesChanged($user, removed: [(int) $role->id]);

        return true;
    }

    public function grantCosmetic(
        User $user,
        CosmeticKind $kind,
        int $itemId,
        DateTimeInterface|DateInterval|null $until = null,
    ): UserCosmetic {
        $row = CosmeticShopService::grant($user, $kind, $itemId);
        $row->expiresAt = self::until($until);
        $row->warnedAt = null;
        $row->saveOrFail();

        return $row;
    }

    public function extendCosmetic(User $user, CosmeticKind $kind, int $itemId, DateInterval $by): UserCosmetic
    {
        $row = UserCosmetic::query()
            ->where(['user_id' => $user->id, 'kind' => $kind->value, 'item_id' => $itemId])
            ->fetchOne();

        if ($row instanceof UserCosmetic && $row->expiresAt === null) {
            return $row;
        }

        return $this->grantCosmetic($user, $kind, $itemId, self::extended($row?->expiresAt, $by));
    }

    /** @return array<int, DateTimeImmutable> role id => expiry, time-limited roles only */
    public static function roleExpiries(User $user): array
    {
        $out = [];
        $rows = UserRole::query()
            ->where('user_id', $user->id)
            ->where('expires_at', '!=', null)
            ->load('role')
            ->fetchAll();

        foreach ($rows as $row) {
            $out[$row->role->id] = $row->expiresAt;
        }

        return $out;
    }

    /**
     * The scheduled sweep. Idempotent: the warning is marked by `warnedAt`, an
     * expired row is deleted, so a second pass over the same moment finds nothing.
     *
     * @return array{warned: int, expired: int}
     */
    public function processExpiries(?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable();
        $horizon = $now->add(new DateInterval(self::WARN_BEFORE));
        $warned = $expired = 0;

        foreach ([UserRole::class, UserCosmetic::class] as $entity) {
            $relations = $entity === UserRole::class ? ['user', 'role'] : ['user'];

            $expiring = $entity::query()
                ->load($relations)
                ->where('expires_at', '>', $now)
                ->where('expires_at', '<=', $horizon)
                ->where('warned_at', null)
                ->orderBy('expires_at')
                ->limit(self::BATCH)
                ->fetchAll();

            foreach ($expiring as $row) {
                $row->warnedAt = $now;
                $row->saveOrFail();
                $warned++;
                self::announce(new GrantExpiringEvent($row->user, $row, self::label($row), $row->expiresAt));
            }

            $due = $entity::query()
                ->load($relations)
                ->where('expires_at', '<=', $now)
                ->orderBy('expires_at')
                ->limit(self::BATCH)
                ->fetchAll();
            foreach ($due as $row) {
                $user = $row->user;
                $label = self::label($row);

                if ($row instanceof UserRole) {
                    $roleId = (int) $row->role->id;
                    $row->delete();
                    $this->rolesChanged($user, removed: [$roleId], cause: RoleChangeCause::Expired);
                } else {
                    CosmeticShopService::revoke($user, CosmeticKind::from($row->kind), $row->itemId);
                }

                $expired++;
                self::announce(new GrantExpiredEvent($user, $row, $label, $row->expiresAt));
            }
        }

        return ['warned' => $warned, 'expired' => $expired];
    }

    private static function isConflict(Throwable $e): bool
    {
        for ($cause = $e; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof ConstrainException) {
                return true;
            }
        }

        return false;
    }

    private static function until(DateTimeInterface|DateInterval|null $until): ?DateTimeImmutable
    {
        return match (true) {
            $until === null => null,
            $until instanceof DateInterval => ( new DateTimeImmutable() )->add($until),
            default => DateTimeImmutable::createFromInterface($until),
        };
    }

    private static function extended(?DateTimeImmutable $current, DateInterval $by): DateTimeImmutable
    {
        $now = new DateTimeImmutable();

        return ( $current !== null && $current > $now ? $current : $now )->add($by);
    }

    private static function label(UserRole|UserCosmetic $row): string
    {
        if ($row instanceof UserRole) {
            return $row->role->name;
        }

        return CosmeticKind::tryFrom($row->kind)?->find($row->itemId)->name ?? $row->kind . ' #' . $row->itemId;
    }

    private static function announce(GrantExpiringEvent|GrantExpiredEvent $event): void
    {
        try {
            events()->dispatch($event, $event::NAME);
        } catch (Throwable $e) {
            logs('cron')->error('Grant event listener failed: ' . $e->getMessage(), ['exception' => $e]);
        }
    }

    /**
     * Role row written: per-request priority memo and role-keyed navbar/layout caches are stale.
     *
     * @param list<int> $added
     * @param list<int> $removed
     */
    private function rolesChanged(
        User $user,
        array $added = [],
        array $removed = [],
        RoleChangeCause $cause = RoleChangeCause::Grant,
    ): void {
        try {
            user()->invalidatePriorityCache($user);
            cache()->deleteByTag(NavbarService::CACHE_TAG);
            cache()->deleteImmediately('flute.global.layout');
        } catch (Throwable $e) {
            logs()->warning('Role cache invalidation failed: ' . $e->getMessage());
        }

        UserRolesChangedEvent::announce($user, $added, $removed, $cause);
    }
}
