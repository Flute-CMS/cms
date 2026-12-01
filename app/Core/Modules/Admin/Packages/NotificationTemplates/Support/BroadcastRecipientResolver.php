<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\NotificationTemplates\Support;

use Cycle\Database\Injection\Fragment;
use Cycle\Database\Injection\Parameter;
use Cycle\Database\Query\SelectQuery;
use DateTimeImmutable;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Studio\Components\Data\UsersOnlineSource;

/**
 * Ascending keyset batches, so a run can stop and resume after any id.
 * Audience keys: target, roles, users, days (period of active / buyers / players), server (players; 0 = any).
 */
final class BroadcastRecipientResolver
{
    public const RECIPIENT_BATCH_SIZE = 500;

    public const TARGETS = ['all', 'roles', 'users', 'online', 'active', 'buyers', 'players'];

    public const PERIOD_TARGETS = ['active', 'buyers', 'players'];

    public const DEFAULT_DAYS = 30;

    /**
     * @param array<string, mixed> $audience
     * @return iterable<list<int>>
     */
    public function batches(array $audience, int $after = 0, int $size = self::RECIPIENT_BATCH_SIZE): iterable
    {
        $size = max(1, $size);
        $last = $after;

        do {
            $query = $this->query($audience);
            if ($query === null) {
                return;
            }

            $ids = $this->extractIds(
                $query->where('u.id', '>', $last)->orderBy('u.id', 'ASC')->limit($size)->fetchAll(),
                'uid',
            );
            if ($ids !== []) {
                $last = max($ids);
                yield $ids;
            }
        } while (count($ids) === $size);
    }

    /** @param array<string, mixed> $audience */
    public function count(array $audience): int
    {
        $query = $this->query($audience);

        return $query === null
            ? 0
            : (int) $query
                ->columns([new Fragment('COUNT(DISTINCT u.id) AS n')])
                ->distinct(false)
                ->run()
                ->fetchColumn();
    }

    /**
     * @param array<string, mixed> $audience
     */
    private function query(array $audience): ?SelectQuery
    {
        $query = db()
            ->select([new Fragment('u.id AS uid')])
            ->from('users as u')
            ->distinct()
            ->where('u.is_temporary', false);
        $since = ( new DateTimeImmutable() )->modify('-' . self::days($audience) . ' days');

        switch ((string) ( $audience['target'] ?? 'all' )) {
            case 'roles':
                $roles = $this->normalizeIdList($audience['roles'] ?? []);
                if ($roles === []) {
                    return null;
                }

                return $query->innerJoin('user_roles as ur')->on('ur.user_id', 'u.id')->where(
                    'ur.role_id',
                    'IN',
                    new Parameter($roles),
                );
            case 'users':
                $users = $this->normalizeIdList($audience['users'] ?? []);

                return $users === [] ? null : $query->where('u.id', 'IN', new Parameter($users));
            case 'online':
                return $query->where('u.last_logged', '>=', new DateTimeImmutable(UsersOnlineSource::WINDOW));
            case 'active':
                return $query->where('u.last_logged', '>=', $since);
            case 'buyers':
                return $query
                    ->innerJoin('payment_invoices as pi')
                    ->on('pi.user_id', 'u.id')
                    ->where('pi.is_paid', true)
                    ->where('pi.paid_at', '>=', $since);
            case 'players':
                $query
                    ->innerJoin('player_identities as pid')
                    ->on('pid.external_ref', 'u.id')
                    ->innerJoin('player_sessions as ps')
                    ->on('ps.player_id', 'pid.player_id')
                    ->where('pid.type', PlayerIdentity::TYPE_USER)
                    ->where('ps.last_seen_at', '>=', $since);
                $server = (int) ( $audience['server'] ?? 0 );

                return $server > 0 ? $query->where('ps.server_id', $server) : $query;
            default:
                return $query;
        }
    }

    /** @param array<string, mixed> $audience */
    public static function days(array $audience): int
    {
        $days = (int) ( $audience['days'] ?? self::DEFAULT_DAYS );

        return $days > 0 ? min($days, 3650) : self::DEFAULT_DAYS;
    }

    /**
     * @return array<int,int>
     */
    public function normalizeIdList(mixed $value): array
    {
        $items = is_array($value) ? $value : [$value];
        $ids = [];

        foreach ($items as $item) {
            if (is_int($item) && $item > 0) {
                $ids[$item] = $item;
            } elseif (is_string($item) && ctype_digit($item) && (int) $item > 0) {
                $ids[(int) $item] = (int) $item;
            }
        }

        sort($ids);

        return $ids;
    }

    /**
     * @param array<int,int> $userIds
     * @return list<User>
     */
    public function fetchUsersByIds(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        return User::query()->where('id', 'IN', new Parameter($userIds))->orderBy('id', 'ASC')->fetchAll();
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @return list<int>
     */
    public function extractIds(array $rows, string $column): array
    {
        $ids = [];

        foreach ($rows as $row) {
            $value = $row[$column] ?? null;
            if (is_int($value) && $value > 0) {
                $ids[$value] = $value;
            } elseif (is_string($value) && ctype_digit($value) && (int) $value > 0) {
                $id = (int) $value;
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }
}
