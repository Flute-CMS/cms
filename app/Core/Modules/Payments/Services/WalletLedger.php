<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Services;

use Flute\Core\Database\Entities\BalanceHistory;
use Flute\Core\Database\Entities\User;
use Flute\Core\Events\UserChangedEvent;
use Flute\Core\Exceptions\BalanceNotEnoughException;
use Flute\Core\Exceptions\UserNotFoundException;
use Flute\Core\Services\BalanceHistoryMeta;
use Flute\Core\Services\BalanceHistoryService;
use Flute\Core\Template\BalanceSignal;
use Throwable;

/**
 * Balance writes for transfers and chargebacks.
 *
 * The caller owns the open transaction; the row lock holds until it commits. Balance is read and written through the DBAL, not the ORM: a `forUpdate()` entity query can hand back a stale heap copy, and a stale base is a double spend.
 * Money is computed in minor units ({@see Minor}); float is only the shape of the
 * public signatures.
 */
final class WalletLedger
{
    /** Lock a user row and return its current balance. */
    public static function lockBalance(int $userId): float
    {
        return Minor::major(self::lockMinor($userId));
    }

    private static function lockMinor(int $userId): int
    {
        $value = db()->select('balance')->from('users')->where('id', $userId)->forUpdate()->run()->fetchColumn();

        if ($value === false || $value === null) {
            throw new UserNotFoundException();
        }

        return Minor::of((string) $value);
    }

    /**
     * Apply a signed delta to the user's balance and write the ledger row.
     *
     * @throws BalanceNotEnoughException a debit would go below zero and $allowNegative is false
     *
     * @return float the balance after the operation
     */
    public static function apply(
        User $user,
        float $delta,
        string $type,
        string $source,
        ?string $description = null,
        ?BalanceHistoryMeta $meta = null,
        bool $allowNegative = false,
    ): float {
        return self::entry($user, $delta, $type, $source, $description, $meta, $allowNegative)->balanceAfter;
    }

    /**
     * {@see apply()}, returning the ledger row it wrote.
     *
     * @throws BalanceNotEnoughException
     */
    public static function entry(
        User $user,
        float $delta,
        string $type,
        string $source,
        ?string $description = null,
        ?BalanceHistoryMeta $meta = null,
        bool $allowNegative = false,
    ): BalanceHistory {
        $deltaMinor = self::minor($delta);
        $afterMinor = self::lockMinor($user->id) + $deltaMinor;

        if ($deltaMinor < 0 && $afterMinor < 0 && !$allowNegative) {
            throw ( new BalanceNotEnoughException() )->setNeededSum(Minor::major(-$afterMinor));
        }

        $after = Minor::major($afterMinor);

        db()->update('users', ['balance' => Minor::decimal($afterMinor)], ['id' => $user->id])->run();
        // Keep the entity (and the ORM heap copy, if the caller holds another instance) in
        // step: the ledger save below persists it under our lock, and anything reading
        // `$user->balance` later in this request sees the real value.
        $user->balance = $after;
        $heap = User::findByPK($user->id);
        if ($heap instanceof User && $heap !== $user) {
            $heap->balance = $after;
        }
        BalanceSignal::raise($user->id);

        return app(BalanceHistoryService::class)->record(
            $user,
            $type,
            Minor::major($deltaMinor),
            $after,
            $source,
            $description,
            $meta,
        );
    }

    /** WalletLedger wrote the new balance into the entity; after a rollback it is the locked one again. */
    public static function resync(User $user, ?float $balance): void
    {
        if ($balance === null) {
            return;
        }

        $user->balance = $balance;
        $heap = User::findByPK($user->id);
        if ($heap instanceof User && $heap !== $user) {
            $heap->balance = $balance;
        }
    }

    /** Fire UserChangedEvent after commit (header balance refresh, webhooks). */
    public static function announce(User $user): void
    {
        try {
            events()->dispatch(new UserChangedEvent($user), UserChangedEvent::NAME);
        } catch (Throwable $e) {
            logs()->error('UserChangedEvent after a wallet operation failed: ' . $e->getMessage());
        }
    }

    public static function minor(int|float|string $amount): int
    {
        return Minor::of($amount);
    }
}
