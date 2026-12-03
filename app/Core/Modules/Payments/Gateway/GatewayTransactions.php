<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway;

use DateTimeImmutable;
use DateTimeInterface;
use RuntimeException;
use Throwable;

/**
 * The gateway's own transactions the site must remember; the only writer of its table, and it
 * never touches an invoice, a balance or a gateway row.
 */
class GatewayTransactions
{
    private const TABLE = 'payment_gateway_transactions';

    public function find(string $gatewayId, string $externalId): ?GatewayTransaction
    {
        $rows = db()
            ->select()
            ->from(self::TABLE)
            ->where(['gateway' => $gatewayId, 'external_id' => $externalId])
            ->limit(1)
            ->fetchAll();

        return isset($rows[0]) ? self::value($rows[0]) : null;
    }

    /** @return list<GatewayTransaction> oldest first */
    public function ofInvoice(string $gatewayId, string $transactionId): array
    {
        return array_values(array_map(
            self::value(...),
            db()
                ->select()
                ->from(self::TABLE)
                ->where(['gateway' => $gatewayId, 'transaction_id' => $transactionId])
                ->orderBy('id')
                ->limit(100)
                ->fetchAll(),
        ));
    }

    /** @return list<GatewayTransaction> created in [from, to], oldest first, at most `$limit` */
    public function between(
        string $gatewayId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        int $limit = 1000,
    ): array {
        return array_values(array_map(
            self::value(...),
            db()
                ->select()
                ->from(self::TABLE)
                ->where('gateway', $gatewayId)
                ->where('created_at', '>=', $from->format('Y-m-d H:i:s'))
                ->where('created_at', '<=', $to->format('Y-m-d H:i:s'))
                ->orderBy('id')
                ->limit($limit)
                ->fetchAll(),
        ));
    }

    /**
     * Insert, or replace the state and fields of the same gateway id. The invoice of a
     * known id never changes.
     *
     * @param array<string, scalar|null> $data
     */
    public function record(
        string $gatewayId,
        string $externalId,
        string $transactionId,
        string $state,
        array $data,
    ): GatewayTransaction {
        $now = ( new DateTimeImmutable() )->format('Y-m-d H:i:s');
        $json = (string) json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $key = ['gateway' => $gatewayId, 'external_id' => $externalId];

        try {
            db()
                ->insert(self::TABLE)
                ->values(
                    $key
                    + [
                        'transaction_id' => $transactionId,
                        'state' => $state,
                        'data' => $json,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ],
                )
                ->run();
        } catch (Throwable $e) {
            // A known id (or the same new id twice at once): the unique key holds one row,
            // its state moves on and its invoice never changes.
            if ($this->find($gatewayId, $externalId) === null) {
                throw $e;
            }

            db()->update(self::TABLE, ['state' => $state, 'data' => $json, 'updated_at' => $now], $key)->run();
        }

        return $this->find($gatewayId, $externalId) ?? throw new RuntimeException('Gateway transaction is gone');
    }

    /** @param array<string, mixed> $row */
    private static function value(array $row): GatewayTransaction
    {
        $data = json_decode((string) ( $row['data'] ?? '' ), true);
        $created = $row['created_at'] ?? 'now';

        return new GatewayTransaction(
            (string) $row['external_id'],
            (string) $row['transaction_id'],
            (string) $row['state'],
            is_array($data) ? $data : [],
            $created instanceof DateTimeInterface
                ? DateTimeImmutable::createFromInterface($created)
                : new DateTimeImmutable((string) $created),
        );
    }
}
