<?php

declare(strict_types = 1);

namespace Flute\Core\Stakes;

use Cycle\Database\Exception\StatementException\ConstrainException;
use Cycle\Database\Injection\Parameter;
use DateTimeImmutable;
use InvalidArgumentException;
use LogicException;
use Throwable;

/** Every write runs inside the caller's transaction, so a stake and the caller's own state change together. */
final class Stakes
{
    public const HELD = 'held';
    public const RELEASED = 'released';
    public const SETTLED = 'settled';
    public const EXPIRED = 'expired';

    private const TABLE = 'stakes';
    private const KEY = '/\A[a-z][a-z0-9_.-]{0,31}\z/';

    /** @var array<string, Purse> */
    private array $purses = [];

    /** @throws InvalidArgumentException a malformed or taken key */
    public function registerPurse(string $key, Purse $purse): void
    {
        if (preg_match(self::KEY, $key) !== 1 || isset($this->purses[$key])) {
            throw new InvalidArgumentException("Stake purse '{$key}' is malformed or taken.");
        }
        $this->purses[$key] = $purse;
    }

    public function hasPurse(string $key): bool
    {
        return isset($this->purses[$key]);
    }

    /**
     * Idempotent by (source, ref): a repeat for the same owner answers the same stake.
     *
     * @return int the stake
     * @throws LogicException outside a transaction, an unknown purse, a ref taken by another owner
     */
    public function hold(
        string $purse,
        int $owner,
        int $amount,
        string $source,
        string $ref,
        string $group,
        DateTimeImmutable $expiresAt,
    ): int {
        self::inTransaction();
        $wallet = $this->purse($purse);
        if ($amount <= 0) {
            throw new InvalidArgumentException('A stake is more than zero.');
        }
        // A cut key would be stored under one name and looked up under another: the stake could not be found again.
        if (mb_strlen($source) > 32 || mb_strlen($ref) > 96 || mb_strlen($group) > 96) {
            throw new InvalidArgumentException('A stake source is at most 32 characters, its ref and group 96.');
        }
        $existing = $this->row($source, $ref);
        if ($existing !== null) {
            if ((int) $existing['owner_id'] !== $owner || $existing['purse'] !== $purse) {
                throw new LogicException("Stake {$source}:{$ref} belongs to another owner.");
            }

            return (int) $existing['id'];
        }
        // A savepoint: on PostgreSQL a failed insert aborts the whole transaction, and the read below would fail too.
        $database = db();
        $database->begin();
        try {
            $id = (int) $database
                ->insert(self::TABLE)
                ->values([
                    'purse' => $purse,
                    'owner_id' => $owner,
                    'amount' => $amount,
                    'payout' => 0,
                    'status' => self::HELD,
                    'source' => $source,
                    'source_ref' => $ref,
                    'group_ref' => $group,
                    'expires_at' => $expiresAt,
                    'created_at' => new DateTimeImmutable(),
                ])
                ->run();
            $database->commit();
        } catch (Throwable $e) {
            try {
                $database->rollback();
            } catch (Throwable) {
                // A deadlock already ended the whole transaction and took the savepoint with it.
                throw $e;
            }
            if (!$e instanceof ConstrainException) {
                throw $e;
            }

            // The same key held at once by another request: that request took the money, answer its stake.
            $existing = $this->row($source, $ref, true) ?? throw $e;
            if ((int) $existing['owner_id'] !== $owner || $existing['purse'] !== $purse) {
                throw new LogicException("Stake {$source}:{$ref} belongs to another owner.");
            }

            return (int) $existing['id'];
        }
        $wallet->take($owner, $amount, "stake:{$id}:take");

        return $id;
    }

    /** @return bool whether it went back */
    public function release(string $source, string $ref, string $reason): bool
    {
        self::inTransaction();
        $row = db()
            ->select()
            ->from(self::TABLE)
            ->where(['source' => $source, 'source_ref' => $ref])
            ->forUpdate()
            ->run()
            ->fetch();

        return is_array($row) && $this->giveBack($row, self::RELEASED, $reason);
    }

    /** @return int how many */
    public function releaseGroup(string $source, string $group, string $reason): int
    {
        self::inTransaction();
        $n = 0;
        foreach (self::byOwner($this->locked($source, $group)) as $row) {
            $n += $this->giveBack($row, self::RELEASED, $reason) ? 1 : 0;
        }

        return $n;
    }

    /**
     * Pays the held stakes of a group out; what the payouts leave of the pot is the fee and is burnt.
     * A group with nothing held is left as it is, so a repeat is a no-op.
     *
     * @param array<int, int> $payouts owner => amount, holders of the group only, all from one purse
     * @param ?int $fee when given, payouts and fee must add up to the pot exactly: a stake the caller did not count
     *     is refused rather than burnt
     * @throws LogicException payouts above the pot or off the fee, an outsider, mixed purses, nothing ever held
     */
    public function settle(string $source, string $group, array $payouts, ?int $fee = null): void
    {
        self::inTransaction();
        $rows = $this->locked($source, $group);
        $held = array_values(array_filter($rows, static fn(array $r): bool => $r['status'] === self::HELD));
        if ($rows === []) {
            throw new LogicException("No stakes in {$source}:{$group}.");
        }
        if ($held === []) {
            return;
        }
        $purses = array_unique(array_column($held, 'purse'));
        $owners = array_map('intval', array_column($held, 'owner_id'));
        $pot = array_sum(array_map('intval', array_column($held, 'amount')));
        if (
            count($purses) !== 1
            || array_diff(array_keys($payouts), $owners) !== []
            || array_filter($payouts, static fn(int $v): bool => $v < 0) !== []
            || array_sum($payouts) > $pot
            || $fee !== null && ( $fee < 0 || ( array_sum($payouts) + $fee ) !== $pot )
        ) {
            throw new LogicException("The settlement of {$source}:{$group} does not fit its stakes.");
        }
        $wallet = $this->purse((string) $purses[0]);
        $paid = [];
        foreach (self::byOwner($held) as $row) {
            $owner = (int) $row['owner_id'];
            // An owner with several stakes in the group is paid on the first of them.
            $payout = isset($paid[$owner]) ? 0 : (int) ( $payouts[$owner] ?? 0 );
            $paid[$owner] = true;
            db()->update(
                self::TABLE,
                ['status' => self::SETTLED, 'payout' => $payout, 'settled_at' => new DateTimeImmutable()],
                ['id' => (int) $row['id']],
            )->run();
            if ($payout > 0) {
                $wallet->give($owner, $payout, "stake:{$row['id']}:win");
            }
        }
    }

    /** @return list<array<string, mixed>> the stakes of a group, oldest first */
    public function holds(string $source, string $group): array
    {
        return array_values(
            db()
                ->select()
                ->from(self::TABLE)
                ->where(['source' => $source, 'group_ref' => $group])
                ->orderBy('id')
                ->fetchAll(),
        );
    }

    public function frozen(string $purse, int $owner): int
    {
        return (int) db()
            ->select()
            ->from(self::TABLE)
            ->where(['purse' => $purse, 'owner_id' => $owner, 'status' => self::HELD])
            ->sum('amount');
    }

    /** @return int how many */
    public function expireDue(int $limit = 100): int
    {
        if ($this->purses === []) {
            return 0;
        }
        // Stakes of a purse whose extension is off wait for it; they must not fill the batch and starve the rest.
        $due = db()
            ->select('id')
            ->from(self::TABLE)
            ->where('status', self::HELD)
            ->where('purse', 'in', new Parameter(array_map(strval(...), array_keys($this->purses))))
            ->where('expires_at', '<=', new DateTimeImmutable())
            ->orderBy('id')
            ->limit($limit)
            ->fetchAll();
        $n = 0;
        foreach ($due as $row) {
            try {
                $n += db()->transaction(function () use ($row): bool {
                    $locked = db()
                        ->select()
                        ->from(self::TABLE)
                        ->where('id', (int) $row['id'])
                        ->forUpdate()
                        ->run()
                        ->fetch();

                    return is_array($locked) && $this->giveBack($locked, self::EXPIRED, 'timeout');
                })
                    ? 1
                    : 0;
            } catch (Throwable $e) {
                logs()->error('Stakes: a stake could not be returned: ' . $e->getMessage(), ['exception' => $e]);
            }
        }

        return $n;
    }

    /** @param array<string, mixed> $row a row read under lock */
    private function giveBack(array $row, string $status, string $reason): bool
    {
        if ($row['status'] !== self::HELD) {
            return false;
        }
        db()->update(
            self::TABLE,
            ['status' => $status, 'reason' => mb_substr($reason, 0, 255), 'settled_at' => new DateTimeImmutable()],
            ['id' => (int) $row['id']],
        )->run();
        $this->purse((string) $row['purse'])->give(
            (int) $row['owner_id'],
            (int) $row['amount'],
            "stake:{$row['id']}:back",
        );

        return true;
    }

    /** @return list<array<string, mixed>> */
    private function locked(string $source, string $group): array
    {
        return array_values(
            db()
                ->select()
                ->from(self::TABLE)
                ->where(['source' => $source, 'group_ref' => $group])
                ->orderBy('id')
                ->forUpdate()
                ->fetchAll(),
        );
    }

    /**
     * Purses lock their owner's row: every settlement takes those locks in one order, so two of them sharing
     * owners never wait on each other crosswise.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private static function byOwner(array $rows): array
    {
        usort(
            $rows,
            static fn(array $a, array $b): int => (
                [(int) $a['owner_id'], (int) $a['id']] <=> [
                    (int) $b['owner_id'],
                    (int) $b['id'],
                ]
            ),
        );

        return $rows;
    }

    /** @return ?array<string, mixed> */
    private function row(string $source, string $ref, bool $locked = false): ?array
    {
        $query = db()->select()->from(self::TABLE)->where(['source' => $source, 'source_ref' => $ref]);
        $row = ( $locked ? $query->forUpdate() : $query )->run()->fetch();

        return is_array($row) ? $row : null;
    }

    private function purse(string $key): Purse
    {
        return $this->purses[$key] ?? throw new LogicException("Stake purse '{$key}' is not registered.");
    }

    private static function inTransaction(): void
    {
        if (db()->getDriver()->getTransactionLevel() === 0) {
            throw new LogicException('Stakes work inside the caller\'s transaction.');
        }
    }
}
