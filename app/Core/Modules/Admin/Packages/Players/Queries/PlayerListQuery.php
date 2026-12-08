<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Players\Queries;

use Cycle\Database\Injection\Parameter;
use DateTimeImmutable;
use Flute\Admin\Packages\Players\Support\PlayerIdentityLabels;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Database\Entities\User;
use Flute\Core\Players\PlayerTimeline;
use Flute\Core\Players\SteamId;

/**
 * Read model of the one Players list: every person once, from players rows plus accounts that have no player row (a union).
 * A row carries `pid` (null for an account-only row) and `uid` (null for game-only). Raw SQL because Cycle's Select
 * cannot express the union; every value is bound and sort keys go through SORT.
 * ponytail: the page is one sort over the union (~0.3 s at 200k rows); the counts are cached for a minute and give
 * the total of an unsearched tab. Once every user-creating path fires UserRegisteredEvent (installer included) the
 * union can go and the list reads `players` alone, by index.
 */
final class PlayerListQuery
{
    /**
     * Qualified by alias: the `u` join has `name` too, and a bare `seen` could resolve to `t.seen`.
     * Name sorts by what the cell shows — a player without its own name shows the account's.
     */
    private const SORT = [
        'lastSeenAt' => 'COALESCE(t.seen, u.last_logged)',
        'createdAt' => 't.created',
        'name' => "COALESCE(NULLIF(t.name, ''), u.name)",
    ];

    private const ONLINE_WINDOW = '-15 minutes';

    /** «Active» on the overview strip: seen in the game or on the site this recently. */
    public const ACTIVE_WINDOW = '-7 days';

    public const TABS = ['online', 'site', 'game', 'banned', 'donators'];

    private const COUNTS_KEY = 'admin.players.counts';

    /**
     * @return array{
     *     rows: list<array<string, mixed>>,
     *     total: int,
     *     moduleColumns: list<array{def: \Flute\Core\Players\Values\ColumnDef, values: array<int, mixed>}>
     * }
     */
    public function paginate(TableState $state, bool $withTotal = true): array
    {
        [$where, $params] = $this->where($state);
        $from = $this->from();

        $filters = $state->filters();
        $segment = (string) ( $filters['segment'] ?? '' );
        unset($filters['segment']);
        $total = match (true) {
            !$withTotal => 0,
            trim($state->search()) === '' && array_filter($filters) === [] => $this->counts()[$segment !== ''
                ? $segment
                : 'all'] ?? 0,
            default => (int) db()->query('SELECT COUNT(*) FROM ' . $from . $where, $params)->fetchColumn(),
        };

        // Unsorted = most recently active first.
        $sort = self::SORT[$state->sort() ?? ''] ?? self::SORT['lastSeenAt'];
        $dir = $state->sort() !== null && strtoupper($state->direction()) === 'ASC' ? 'ASC' : 'DESC';

        $page = db()
            ->query(
                'SELECT t.pid, t.uid, '
                    . $this->seenExpr()
                    . ' AS seen, t.created, t.name FROM '
                    . $from
                    . $where
                    . " ORDER BY {$sort} IS NULL, {$sort} {$dir}, t.pid, t.uid LIMIT "
                    . max(1, $state->perPage())
                    . ' OFFSET '
                    . max(0, $state->offset()),
                $params,
            )
            ->fetchAll();

        $pids = array_values(array_filter(array_map(static fn(array $r): int => (int) $r['pid'], $page)));
        $uids = array_values(array_filter(array_map(static fn(array $r): int => (int) $r['uid'], $page)));

        $players = $this->byId(Player::class, $pids, 'identities');
        // blocksReceived: status() asks isBlocked() per row — one lazy query each otherwise.
        $users = $this->byId(User::class, $uids, ['roles', 'blocksReceived']);
        $moduleColumns = app(PlayerTimeline::class)->listColumns($pids);

        $rows = [];
        foreach ($page as $r) {
            $player = $players[(int) $r['pid']] ?? null;
            $user = $users[(int) $r['uid']] ?? null;
            $row = $this->toRow($r, $player, $user, $user !== null && self::isStaff($user));

            foreach ($moduleColumns as $column) {
                $row[$column['def']->key] = $player !== null ? $column['values'][$player->id] ?? null : null;
            }

            $rows[] = $row;
        }

        return ['rows' => $rows, 'total' => $total, 'moduleColumns' => $moduleColumns];
    }

    /**
     * Unfiltered: a tab label counts the tab, not the current search.
     *
     * @return array{all: int, online: int, active: int, site: int, game: int, banned: int, donators: int}
     */
    public function counts(): array
    {
        return cache()->callback(self::COUNTS_KEY, fn(): array => $this->countAll(), 60);
    }

    /** @return array{all: int, online: int, active: int, site: int, game: int, banned: int, donators: int} */
    private function countAll(): array
    {
        $row = db()
            ->query('SELECT COUNT(*) AS c_all, '
                . 'COALESCE(SUM('
                . $this->seenExpr()
                . ' >= ?), 0) AS c_online, '
                . 'COALESCE(SUM('
                . $this->seenExpr()
                . ' >= ?), 0) AS c_active, '
                . 'COALESCE(SUM(u.id IS NOT NULL), 0) AS c_site, '
                . 'COALESCE(SUM(t.uid IS NULL), 0) AS c_game, '
                . 'COALESCE(SUM('
                . $this->bannedExpr()
                . '), 0) AS c_banned, '
                . 'COALESCE(SUM('
                . $this->donatorExpr()
                . '), 0) AS c_donators '
                . 'FROM '
                . $this->from(), [
                new DateTimeImmutable(self::ONLINE_WINDOW),
                new DateTimeImmutable(self::ACTIVE_WINDOW),
                new DateTimeImmutable(),
            ])
            ->fetch();

        return [
            'all' => (int) ( $row['c_all'] ?? 0 ),
            'online' => (int) ( $row['c_online'] ?? 0 ),
            'active' => (int) ( $row['c_active'] ?? 0 ),
            'site' => (int) ( $row['c_site'] ?? 0 ),
            'game' => (int) ( $row['c_game'] ?? 0 ),
            'banned' => (int) ( $row['c_banned'] ?? 0 ),
            'donators' => (int) ( $row['c_donators'] ?? 0 ),
        ];
    }

    /**
     * `players` ∪ account-only users (alias `t`: pid, uid, name, seen, created),
     * joined to the live account row (alias `u`). Chart sources count over it too.
     */
    public function from(): string
    {
        $p = $this->t('players');
        $i = $this->t('player_identities');
        $u = $this->t('users');

        return (
            '(SELECT p.id AS pid, pu.uid, p.name, p.last_seen_at AS seen, p.created_at AS created'
            . " FROM {$p} p LEFT JOIN (SELECT player_id, MIN(CAST(external_ref AS UNSIGNED)) AS uid FROM {$i}"
            . " WHERE type = 'user' GROUP BY player_id) pu ON pu.player_id = p.id"
            . ' UNION ALL'
            . " SELECT NULL, uo.id, uo.name, NULL, uo.created_at FROM {$u} uo"
            . ' WHERE uo.deleted_at IS NULL AND uo.is_temporary = 0'
            // Compared as numbers: a string compare across collations (a utf8mb3 table, another connection
            // collation) drops the index and turns this into users × identities — seconds per query at 18k users.
            . " AND uo.id NOT IN (SELECT CAST(pi.external_ref AS UNSIGNED) FROM {$i} pi WHERE pi.type = 'user')"
            . ") t LEFT JOIN {$u} u ON u.id = t.uid AND u.deleted_at IS NULL"
        );
    }

    /**
     * @return array{0: string, 1: list<mixed>}
     */
    private function where(TableState $state): array
    {
        $sql = [];
        $params = [];
        $filters = $state->filters();

        $q = trim($state->search());
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $i = $this->t('player_identities');
            $s = $this->t('user_social_networks');
            $terms = [$like];
            $steam = SteamId::toSteam64($q);
            if ($steam !== null && $steam !== $q) {
                $terms[] = '%' . $steam . '%';
            }

            $or = [];
            foreach ($terms as $term) {
                $or[] =
                    't.name LIKE ? OR u.email LIKE ? OR u.login LIKE ?'
                    . " OR EXISTS (SELECT 1 FROM {$i} si WHERE si.player_id = t.pid AND si.external_ref LIKE ?)"
                    . " OR EXISTS (SELECT 1 FROM {$s} sn WHERE sn.user_id = u.id AND sn.value LIKE ?)";
                array_push($params, $term, $term, $term, $term, $term);
            }
            $sql[] = '(' . implode(' OR ', $or) . ')';
        }

        switch ((string) ( $filters['segment'] ?? '' )) {
            case 'online':
                $sql[] = $this->seenExpr() . ' >= ?';
                $params[] = new DateTimeImmutable(self::ONLINE_WINDOW);

                break;
            case 'site':
                $sql[] = 'u.id IS NOT NULL';

                break;
            case 'game':
                $sql[] = 't.uid IS NULL';

                break;
            case 'banned':
                $sql[] = $this->bannedExpr();
                $params[] = new DateTimeImmutable();

                break;
            case 'donators':
                $sql[] = $this->donatorExpr();

                break;
        }

        if (( $filters['status'] ?? '' ) === 'unverified') {
            $sql[] = 'u.verified = 0';
        }

        $role = (string) ( $filters['role'] ?? '' );
        if ($role !== '' && ctype_digit($role)) {
            $sql[] =
                'EXISTS (SELECT 1 FROM '
                . $this->t('user_roles')
                . ' ur WHERE ur.user_id = u.id AND ur.role_id = ? AND (ur.expires_at IS NULL OR ur.expires_at > ?))';
            $params[] = (int) $role;
            $params[] = new DateTimeImmutable();
        }

        if (preg_match('/^(\d+)d$/', (string) ( $filters['period'] ?? '' ), $m) === 1) {
            $sql[] = 't.created >= ?';
            $params[] = new DateTimeImmutable('-' . $m[1] . ' days');
        }

        return [$sql === [] ? '' : ' WHERE ' . implode(' AND ', $sql), $params];
    }

    private function seenExpr(): string
    {
        return self::SORT['lastSeenAt'];
    }

    /** One bound parameter: now. */
    private function bannedExpr(): string
    {
        return (
            'EXISTS (SELECT 1 FROM '
            . $this->t('user_blocks')
            . ' b WHERE b.user_id = u.id AND b.is_active = 1 AND (b.blocked_until IS NULL OR b.blocked_until > ?))'
        );
    }

    private function donatorExpr(): string
    {
        return (
            'EXISTS (SELECT 1 FROM ' . $this->t('payment_invoices') . ' pv WHERE pv.user_id = u.id AND pv.is_paid = 1)'
        );
    }

    private function t(string $table): string
    {
        return (string) db()->getPrefix() . $table;
    }

    /**
     * @template T of Player|User
     * @param class-string<T> $class
     * @param list<int> $ids
     * @param string|list<string> $load
     * @return array<int, T>
     */
    private function byId(string $class, array $ids, string|array $load): array
    {
        if ($ids === []) {
            return [];
        }

        $map = [];
        foreach (rep($class)->select()->load($load)->where('id', 'IN', new Parameter($ids))->fetchAll() as $entity) {
            $map[$entity->id] = $entity;
        }

        return $map;
    }

    private static function isStaff(User $user): bool
    {
        foreach ($user->roles as $role) {
            if ($role->priority > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $r
     * @return array<string, mixed>
     */
    private function toRow(array $r, ?Player $player, ?User $user, bool $staff): array
    {
        $identities = [];
        foreach ($player->identities ?? [] as $identity) {
            $identities[] = [
                'icon' => PlayerIdentityLabels::icon($identity->type),
                'label' => PlayerIdentityLabels::label($identity->type),
                'ref' => (string) $identity->externalRef,
            ];
        }
        if ($player === null && $user !== null) {
            $identities[] = [
                'icon' => PlayerIdentityLabels::icon(PlayerIdentity::TYPE_USER),
                'label' => PlayerIdentityLabels::label(PlayerIdentity::TYPE_USER),
                'ref' => (string) $user->id,
            ];
        }

        $seen = $r['seen'] !== null ? new DateTimeImmutable((string) $r['seen']) : null;
        $name = (string) ( $r['name'] ?? '' );
        $url = $player !== null
            ? (string) url(route('admin.players.show', ['player' => $player->id]))
            : (string) url(route('admin.players.user', ['user' => (int) $r['uid']]));

        return [
            'id' => $player !== null ? (string) $player->id : 'u' . (int) $r['uid'],
            // The linked site account (null for game-only players): quick-action surfaces take it.
            'userId' => $user?->id,
            'url' => $url,
            '_href' => $url,
            'name' => $name !== '' ? $name : $user->name ?? '#' . ( $player->id ?? $r['uid'] ),
            'subtitle' => $user !== null ? (string) ( $user->email ?: $user->login ) : '',
            'avatar' => $user !== null ? $user->getAvatarUrl() : '',
            'identities' => $identities,
            'staff' => $staff,
            'roles' => $this->roles($user),
            'balance' => $user !== null
                ? number_format($user->balance, 2, '.', ' ') . ' ' . config('lk.currency_view')
                : '',
            'status' => $this->status($seen, $user, (int) $r['uid'] > 0),
            'createdAt' => $r['created'] !== null
                ? ( new DateTimeImmutable((string) $r['created']) )->format('d.m.Y')
                : '',
            'lastSeenAt' => $seen?->format('d.m.Y H:i') ?? '—',
        ];
    }

    /** @return list<array{name: string, color: ?string}> */
    private function roles(?User $user): array
    {
        $out = [];
        foreach ($user?->getSortedRoles() ?? [] as $role) {
            $out[] = ['name' => (string) $role->name, 'color' => $role->color ?: null];
        }

        return $out;
    }

    /**
     * Only core facts — game-side punishments belong to their module and show on
     * the detail page. A linked account the batch could not load (temporary or
     * deleted) reads as «temporary», never as «no site account».
     *
     * @return array{key: string, tone: string, label: string}
     */
    private function status(?DateTimeImmutable $seen, ?User $user, bool $hasAccount): array
    {
        $of = static fn(string $key, string $tone): array => [
            'key' => $key,
            'tone' => $tone,
            'label' => __('admin-players.directory.status.' . $key),
        ];

        return match (true) {
            $user !== null && $user->isBlocked() => $of('blocked', 'danger'),
            !$hasAccount => $of('game_only', 'muted'),
            $user === null => $of('temporary', 'muted'),
            $seen !== null && $seen >= new DateTimeImmutable(self::ONLINE_WINDOW) => $of('online', 'success'),
            !$user->verified => $of('unverified', 'warning'),
            default => $of('ok', 'muted'),
        };
    }
}
