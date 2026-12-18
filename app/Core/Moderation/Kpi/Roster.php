<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Kpi;

use Cycle\Database\Injection\Parameter;
use DateTimeImmutable;
use Flute\Core\Database\Entities\StaffMember;
use Flute\Core\Database\Entities\User;
use Flute\Core\Moderation\UserLookup;

/** Who is staff: holders of the staff roles; joining and leaving dates are kept by track(). */
final class Roster
{
    /** @var array<int, array{name: string, priority: int}>|null */
    private ?array $roles = null;

    /**
     * Staff during `[$from, $to)`: those holding a staff role now, and those who left within it.
     *
     * @return array<int, array{user: int, player: ?int, group: string, joined: ?DateTimeImmutable, left: ?DateTimeImmutable}> by account id
     */
    public function between(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $out = [];
        foreach ($this->holders() as $userId => $group) {
            $out[$userId] = ['user' => $userId, 'player' => null, 'group' => $group, 'joined' => null, 'left' => null];
        }
        $members = $this->members();
        foreach ($members as $userId => $member) {
            if (!isset($out[$userId]) && ( $member->leftAt === null || $member->leftAt < $from )) {
                continue;
            }
            if ($member->joinedAt !== null && $member->joinedAt >= $to) {
                unset($out[$userId]);

                continue;
            }
            $out[$userId] ??= ['user' => $userId, 'player' => null, 'group' => '', 'joined' => null, 'left' => null];
            $out[$userId]['joined'] = $member->joinedAt;
            $out[$userId]['left'] = isset($this->holders()[$userId]) ? null : $member->leftAt;
        }
        $players = app(UserLookup::class)->playerIds(array_keys($out));
        foreach ($out as $userId => $row) {
            $out[$userId]['player'] = $players[$userId] ?? null;
        }
        ksort($out);

        return $out;
    }

    public function isStaff(User|int $user): bool
    {
        return isset($this->holders()[$user instanceof User ? $user->id : $user]);
    }

    /** @return array<int|string, string> group key (the role id) => role name, senior first */
    public function groups(): array
    {
        $out = [];
        foreach ($this->staffRoles() as $id => $role) {
            $out[(string) $id] = $role['name'];
        }

        return $out;
    }

    public function groupLabel(string $key): string
    {
        return $this->groups()[$key] ?? ( $key === '' ? (string) __('staff_kpi.group.none') : '#' . $key );
    }

    /**
     * Keeps the dates of joining and leaving the staff, after the account's roles changed: only a move
     * across the line counts (another staff role on top of one changes nothing).
     *
     * @param list<int> $added role ids
     * @param list<int> $removed role ids
     */
    public function track(User $user, array $added, array $removed): void
    {
        $this->holdersCache = null;
        $staff = array_keys($this->staffRoles());
        $now = $this->isStaff($user);
        $held = array_map(
            intval(...),
            array_column(
                db()->select('role_id')->from('user_roles')->where('user_id', $user->id)->fetchAll(),
                'role_id',
            ),
        );
        $before = array_merge(array_diff($held, $added), $removed);
        $was = array_intersect($before, $staff) !== [];
        if ($was === $now) {
            return;
        }
        $member = StaffMember::findOne(['userId' => $user->id]) ?? new StaffMember();
        $member->userId = $user->id;
        if ($now) {
            $member->joinedAt = new DateTimeImmutable();
            $member->leftAt = null;
        } else {
            $member->leftAt = new DateTimeImmutable();
        }
        $member->saveOrFail();
    }

    /** @var array<int, string>|null */
    private ?array $holdersCache = null;

    /** @return array<int, string> account id => group key (the senior staff role) */
    private function holders(): array
    {
        if ($this->holdersCache !== null) {
            return $this->holdersCache;
        }
        $roles = $this->staffRoles();
        if ($roles === []) {
            return $this->holdersCache = [];
        }
        $out = [];
        $now = new DateTimeImmutable();
        foreach (db()
            ->select('user_id', 'role_id', 'expires_at')
            ->from('user_roles')
            ->where('role_id', 'IN', new Parameter(array_keys($roles)))
            ->fetchAll() as $row) {
            if ($row['expires_at'] !== null && new DateTimeImmutable((string) $row['expires_at']) <= $now) {
                continue;
            }
            $userId = (int) $row['user_id'];
            $role = (int) $row['role_id'];
            $held = $out[$userId] ?? null;
            if ($held === null || $roles[$role]['priority'] > $roles[(int) $held]['priority']) {
                $out[$userId] = (string) $role;
            }
        }

        return $this->holdersCache = $out;
    }

    /** @return array<int, StaffMember> */
    private function members(): array
    {
        $out = [];
        foreach (StaffMember::findAll() as $member) {
            $out[$member->userId] = $member;
        }

        return $out;
    }

    /** @return array<int, array{name: string, priority: int}> the chosen roles, else every role granting a permission */
    private function staffRoles(): array
    {
        if ($this->roles !== null) {
            return $this->roles;
        }
        $chosen = Settings::roles();
        $query = db()->select('id', 'name', 'priority')->from('roles')->orderBy('priority', 'DESC');
        $query = $chosen !== []
            ? $query->where('id', 'IN', new Parameter($chosen))
            : $query->where(
                'id',
                'IN',
                // A player role carries rights too (profile, comments): only admin and moderation rights make staff.
                db()
                    ->select('rp.role_id')
                    ->from('role_permissions AS rp')
                    ->innerJoin('permissions', 'p')
                    ->on('p.id', 'rp.permission_id')
                    ->where(static function ($q): void {
                        $q
                            ->where('p.name', 'admin')
                            ->orWhere('p.name', 'LIKE', 'admin.%')
                            ->orWhere('p.name', 'LIKE', 'moderation.%');
                    }),
            );
        $out = [];
        foreach ($query->fetchAll() as $row) {
            $out[(int) $row['id']] = ['name' => (string) $row['name'], 'priority' => (int) $row['priority']];
        }

        return $this->roles = $out;
    }

    /** Settings changed: the roles are read again. */
    public function forget(): void
    {
        $this->roles = null;
        $this->holdersCache = null;
    }
}
