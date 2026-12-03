<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Services;

use Cycle\Database\DatabaseInterface;
use Flute\Core\Database\Entities\BalanceHistory;

/**
 * Reads `balance_purchases` rows for {@see Purchase}.
 *
 * @internal
 */
final class PurchaseRows
{
    /**
     * @param bool $lock only for a purchase known to exist: locking a missing key locks its gap
     * @return array<string, mixed>|null
     */
    public static function row(
        DatabaseInterface $database,
        string $source,
        string $reference,
        bool $lock = false,
    ): ?array {
        $select = $database
            ->select()
            ->from('balance_purchases')
            ->where('source', $source)
            ->where('reference', $reference);
        $row = ( $lock ? $select->forUpdate() : $select )->run()->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * Called under the purchase row's lock, so two calls with one key never both miss.
     *
     * @param array<string, mixed> $row
     */
    public static function refundKeyUsed(DatabaseInterface $database, array $row, string $refundKey): bool
    {
        // ponytail: scans the buyer's refund rows of this seller since the purchase; a table of refunds with a unique key if that grows.
        $refunds = $database
            ->select('additional')
            ->from('balance_histories')
            ->where('user_id', (int) $row['user_id'])
            ->where('type', BalanceHistory::TYPE_REFUND)
            ->where('source', (string) $row['source'])
            ->where('created_at', '>=', $row['created_at'])
            ->run()
            ->fetchAll();

        foreach ($refunds as $refund) {
            $meta = json_decode((string) $refund['additional'], true);
            if (
                is_array($meta)
                && ( $meta['reference'] ?? null ) === $row['reference']
                && ( $meta[Purchase::REFUND_KEY] ?? null ) === $refundKey
            ) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, mixed> $row */
    public static function amount(array $row): float
    {
        return Minor::major(Minor::of((string) $row['amount']));
    }

    /**
     * A purchase refunded before the amount was recorded has only the date: all of it went back.
     *
     * @param array<string, mixed> $row
     */
    public static function refundedMinor(array $row): int
    {
        return $row['refunded_at'] !== null
            ? Minor::of((string) $row['amount'])
            : Minor::of((string) ( $row['refunded_amount'] ?? '0' ));
    }

    /** @param array<string, mixed> $row */
    public static function result(array $row, bool $replayed, mixed $delivered = null): PurchaseResult
    {
        return new PurchaseResult(
            (int) $row['id'],
            self::amount($row),
            (int) $row['ledger_id'],
            $replayed,
            $row['refunded_at'] !== null,
            $delivered,
            Minor::major(self::refundedMinor($row)),
        );
    }
}
