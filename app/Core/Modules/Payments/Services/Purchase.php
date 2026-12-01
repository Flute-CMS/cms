<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Services;

use Cycle\Database\DatabaseInterface;
use Cycle\Database\Driver\DriverInterface;
use Cycle\Database\Exception\StatementException\ConstrainException;
use DateTimeImmutable;
use Flute\Core\Database\Entities\BalanceHistory;
use Flute\Core\Database\Entities\User;
use Flute\Core\Exceptions\BalanceNotEnoughException;
use Flute\Core\Exceptions\UserNotFoundException;
use Flute\Core\Modules\Payments\Events\PurchaseCompletedEvent;
use Flute\Core\Modules\Payments\Events\PurchaseRefundedEvent;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use Flute\Core\Modules\Payments\Exceptions\WalletException;
use Flute\Core\Queue\Jobs\DispatchDomainEventJob;
use Flute\Core\Queue\OutboxService;
use Flute\Core\Services\BalanceHistoryMeta;
use InvalidArgumentException;
use LogicException;
use Throwable;

/**
 * One way to sell for the balance: debit, delivery and the purchase row commit together or not at all; `(source, reference)` makes a repeat harmless.
 */
final class Purchase
{
    private const SOURCE_MAX = 64;

    private const REFERENCE_MAX = 191;

    public const REFUND_KEY = 'refund_key';

    /**
     * Charges `$price` and runs `$deliver` in one transaction; a throw from `$deliver` undoes the debit.
     * A repeat of an applied key charges nothing, does not call `$deliver` and returns the first purchase with `replayed = true`.
     * Events and the balance announcement follow the commit.
     *
     * @param string $source the seller (module id), at most 64 characters
     * @param string $reference the seller's id of this order, unique within `$source`, at most 191 characters
     * @param callable(): mixed $deliver writes what was bought; database writes only, no notifications or HTTP
     *
     * @throws BalanceNotEnoughException {@see BalanceNotEnoughException::getNeededSum()} is the shortfall
     * @throws WalletException spending is blocked by an open chargeback; the message is user-facing
     * @throws InvalidArgumentException price not positive, empty or oversized key
     * @throws LogicException called inside another transaction, or the key belongs to another buyer
     */
    public static function run(
        User $buyer,
        float $price,
        string $source,
        string $reference,
        callable $deliver,
        ?BalanceHistoryMeta $meta = null,
        ?string $description = null,
    ): PurchaseResult {
        [$source, $reference] = self::key($source, $reference);

        if (!is_finite($price) || WalletLedger::minor($price) <= 0) {
            throw new InvalidArgumentException('Purchase price must be positive.');
        }
        $price = Minor::major(WalletLedger::minor($price));

        $database = self::outsideTransaction();
        self::begin($database);
        $locked = null;

        try {
            // The buyer's row lock goes first: every later read sees what a concurrent
            // call with the same key or the same money has committed.
            $locked = WalletLedger::lockBalance($buyer->id);

            // Read without a lock: a locking read of a key that is not there yet holds the gap
            // of the index, and two buyers holding one gap end each other's insert as a deadlock.
            // The buyer's lock already orders calls of one key; the unique index decides the rest.
            $existing = PurchaseRows::row($database, $source, $reference);
            if ($existing !== null) {
                $database->rollback();

                return self::replay($existing, $buyer, $source, $reference);
            }

            ChargebackService::assertCanSpend($buyer->id);

            $entry = WalletLedger::entry(
                $buyer,
                -$price,
                BalanceHistory::TYPE_PURCHASE,
                $source,
                $description,
                self::meta($meta, $reference),
            );

            $purchaseId = (int) $database
                ->insert('balance_purchases')
                ->values([
                    'user_id' => $buyer->id,
                    'source' => $source,
                    'reference' => $reference,
                    'amount' => $price,
                    'ledger_id' => $entry->id,
                    'created_at' => new DateTimeImmutable(),
                ])
                ->run();

            $delivered = $deliver();

            app(OutboxService::class)->append(PurchaseCompletedEvent::NAME, [
                'queue_job' => DispatchDomainEventJob::class,
                'data' => [
                    'event' => PurchaseCompletedEvent::NAME,
                    'purchase_id' => $purchaseId,
                    'user_id' => $buyer->id,
                    'amount' => $price,
                    'source' => $source,
                    'reference' => $reference,
                    'ledger_id' => $entry->id,
                ],
            ]);

            $database->commit();
        } catch (Throwable $e) {
            $database->rollback();
            WalletLedger::resync($buyer, $locked);

            $existing = $e instanceof ConstrainException ? PurchaseRows::row($database, $source, $reference) : null;
            if ($existing !== null) {
                return self::replay($existing, $buyer, $source, $reference);
            }

            throw $e;
        }

        WalletLedger::announce($buyer);
        ReversalLedger::announce(
            new PurchaseCompletedEvent($buyer, $price, $source, $reference, $purchaseId, $entry->id),
            PurchaseCompletedEvent::NAME,
        );

        return new PurchaseResult($purchaseId, $price, $entry->id, delivered: $delivered);
    }

    /**
     * Return the money of a purchase to its buyer: all that is left of it, or `$amount`.
     * Returns never exceed what was charged. A repeat of `$refundKey` returns the money once; a purchase with nothing left changes nothing.
     * `$within` takes the goods back in the same transaction; without it the caller does that before or after.
     *
     * @param ?float $amount part to return, balance units; null = everything not returned yet
     * @param null|callable(float): mixed $within gets the returned amount; database writes only, a throw undoes the refund
     * @param ?string $refundKey the caller's id of this refund, unique within the purchase; a repeat is not checked against `$amount`
     *
     * @throws PaymentException no purchase with this key, or `$amount` is more than is left
     * @throws InvalidArgumentException `$amount` not positive
     * @throws LogicException called inside another transaction
     */
    public static function refund(
        string $source,
        string $reference,
        ?string $description = null,
        ?BalanceHistoryMeta $meta = null,
        ?float $amount = null,
        ?callable $within = null,
        ?string $refundKey = null,
    ): PurchaseResult {
        [$source, $reference] = self::key($source, $reference);
        if ($amount !== null && ( !is_finite($amount) || WalletLedger::minor($amount) <= 0 )) {
            throw new InvalidArgumentException('Refund amount must be positive.');
        }
        $database = self::outsideTransaction();

        $userId = $database
            ->select('user_id')
            ->from('balance_purchases')
            ->where('source', $source)
            ->where('reference', $reference)
            ->run()
            ->fetchColumn();
        if ($userId === false || $userId === null) {
            throw new PaymentException("Purchase wasn't found");
        }

        $user = User::findByPK((int) $userId);
        if (!$user instanceof User) {
            throw new UserNotFoundException();
        }

        self::begin($database);
        $locked = null;

        try {
            $locked = WalletLedger::lockBalance($user->id);

            $row = PurchaseRows::row($database, $source, $reference, lock: true);
            if ($row === null) {
                throw new PaymentException("Purchase wasn't found");
            }

            $left = Minor::of((string) $row['amount']) - PurchaseRows::refundedMinor($row);
            $refundKey = $refundKey !== null ? trim($refundKey) : '';
            if ($left <= 0 || $refundKey !== '' && PurchaseRows::refundKeyUsed($database, $row, $refundKey)) {
                $database->rollback();

                return PurchaseRows::result($row, replayed: true);
            }

            $part = $amount === null ? $left : WalletLedger::minor($amount);
            if ($part > $left) {
                throw new PaymentException('Refund is more than is left of the purchase');
            }
            $returned = Minor::major($part);

            $entry = WalletLedger::entry(
                $user,
                $returned,
                BalanceHistory::TYPE_REFUND,
                $source,
                $description,
                $refundKey !== ''
                    ? self::meta($meta, $reference)->set(self::REFUND_KEY, $refundKey)
                    : self::meta($meta, $reference),
            );

            $change = ['refund_ledger_id' => $entry->id];
            // A database without the column yet still refunds in full, as before.
            if (array_key_exists('refunded_amount', $row)) {
                $change['refunded_amount'] =
                    $row['refunded_amount'] = Minor::decimal(PurchaseRows::refundedMinor($row) + $part);
            } elseif ($part !== $left) {
                throw new LogicException('Partial refunds need the refunded_amount column: run the migrations.');
            }
            // After the sum: a set date alone already reads as "all of it went back".
            if ($part === $left) {
                $change['refunded_at'] = $row['refunded_at'] = new DateTimeImmutable();
            }
            $database->update('balance_purchases', $change, ['id' => (int) $row['id']])->run();

            $delivered = $within !== null ? $within($returned) : null;

            app(OutboxService::class)->append(PurchaseRefundedEvent::NAME, [
                'queue_job' => DispatchDomainEventJob::class,
                'data' => [
                    'event' => PurchaseRefundedEvent::NAME,
                    'purchase_id' => (int) $row['id'],
                    'user_id' => $user->id,
                    'amount' => $returned,
                    'source' => $source,
                    'reference' => $reference,
                    'ledger_id' => $entry->id,
                    'full' => $part === $left,
                ],
            ]);

            $database->commit();
        } catch (Throwable $e) {
            $database->rollback();
            WalletLedger::resync($user, $locked);

            throw $e;
        }

        WalletLedger::announce($user);
        ReversalLedger::announce(
            new PurchaseRefundedEvent(
                $user,
                $returned,
                $source,
                $reference,
                (int) $row['id'],
                $entry->id,
                $part === $left,
            ),
            PurchaseRefundedEvent::NAME,
        );

        return PurchaseRows::result($row, replayed: false, delivered: $delivered);
    }

    private static function meta(?BalanceHistoryMeta $meta, string $reference): BalanceHistoryMeta
    {
        return ( $meta !== null ? clone $meta : BalanceHistoryMeta::make() )->set('reference', $reference);
    }

    /** @return array{0: string, 1: string} */
    private static function key(string $source, string $reference): array
    {
        $source = trim($source);
        $reference = trim($reference);

        if (
            $source === ''
            || $reference === ''
            || mb_strlen($source) > self::SOURCE_MAX
            || mb_strlen($reference) > self::REFERENCE_MAX
        ) {
            throw new InvalidArgumentException('Purchase source and reference must be non-empty and fit the key.');
        }

        return [$source, $reference];
    }

    /** The events below must follow a durable commit; inside another transaction ours is only a savepoint. */
    private static function outsideTransaction(): DatabaseInterface
    {
        $database = db();

        if ($database->getDriver()->getTransactionLevel() > 0) {
            throw new LogicException('A purchase must not run inside another database transaction');
        }

        return $database;
    }

    /**
     * Read committed: every statement sees what is committed by then, so the row `$deliver`
     * locks after waiting for another buyer is never "changed since last read", and writes
     * hold no gap of an index.
     */
    private static function begin(DatabaseInterface $database): void
    {
        $database->begin(DriverInterface::ISOLATION_READ_COMMITTED);
    }

    /** @param array<string, mixed> $existing */
    private static function replay(array $existing, User $buyer, string $source, string $reference): PurchaseResult
    {
        if ((int) $existing['user_id'] !== $buyer->id) {
            throw new LogicException("Purchase key [{$source}, {$reference}] belongs to another buyer.");
        }

        return PurchaseRows::result($existing, replayed: true);
    }
}
