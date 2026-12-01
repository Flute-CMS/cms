<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway;

use Cycle\Database\Exception\StatementException\ConstrainException;
use Cycle\Database\Injection\Expression;
use DateTimeImmutable;
use Flute\Core\Database\Entities\PaymentWebhookEvent;
use Flute\Core\Modules\Payments\Services\Minor;
use Flute\Core\Modules\Payments\Services\WalletLedger;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Claims a verified event by its key (the unique index makes two deliveries meet) and records the outcome.
 * A shortcut and a trail only: the credit and reversal paths stay idempotent on their own.
 *
 * Not final: unit tests keep it in memory.
 */
class EventJournal
{
    private const TABLE = 'payment_webhook_events';

    /**
     * Claim the event. `processed` = an earlier delivery was already applied; anything
     * else (new, interrupted, failed, refused) is to be applied now.
     *
     * @param array<string, string> $http masked request columns ({@see Support\NotificationMasker::snapshot()})
     *
     * @throws Throwable the journal is unavailable — nothing may be applied
     *
     * @return array{id: int, processed: bool}
     */
    public function capture(string $gatewayId, GatewayEvent $event, string $origin, array $http = []): array
    {
        $key = self::key($event);
        [$amountMinor, $currency] = self::amount($event);

        try {
            $id = db()
                ->insert(self::TABLE)
                ->values([
                    'gateway' => $gatewayId,
                    'event_key' => $key,
                    'event_id' => $event->eventId,
                    'origin' => substr($origin, 0, 12),
                    'type' => $event->type->value,
                    'transaction_id' => self::cut($event->transactionId, 64),
                    'external_id' => self::cut($event->externalId, 128),
                    'amount_minor' => $amountMinor,
                    'currency' => $currency,
                    'cumulative' => $event->cumulative ?: null,
                    'event_reason' => $event->reason !== '' ? self::cut($event->reason, 255) : null,
                    'state' => PaymentWebhookEvent::STATE_PROCESSING,
                    'received_at' => new DateTimeImmutable(),
                ] + $http)
                ->run();

            return ['id' => (int) $id, 'processed' => false];
        } catch (ConstrainException) {
            // The key is taken: this is a repeat, or the same event arriving twice at once.
            return $this->claimed($gatewayId, $key);
        }
    }

    /** @return array{id: int, processed: bool} */
    private function claimed(string $gatewayId, string $key): array
    {
        $row = db()
            ->select('id', 'state')
            ->from(self::TABLE)
            ->where('gateway', $gatewayId)
            ->where('event_key', $key)
            ->run()
            ->fetch();

        if (!is_array($row)) {
            throw new RuntimeException('Journal row disappeared while it was being claimed');
        }

        db()->update(self::TABLE, ['attempts' => new Expression('attempts + 1')], ['id' => (int) $row['id']])->run();

        return ['id' => (int) $row['id'], 'processed' => $row['state'] === PaymentWebhookEvent::STATE_PROCESSED];
    }

    /**
     * Close the row as processed unless another delivery of the event already did.
     *
     * @return bool true for the one delivery that closed it
     */
    public function settle(int $id, string $reason): bool
    {
        return (
            db()
                ->update(self::TABLE)
                ->values([
                    'state' => PaymentWebhookEvent::STATE_PROCESSED,
                    'reason' => $reason,
                    'processed_at' => new DateTimeImmutable(),
                ])
                ->where('id', $id)
                ->where('state', '!=', PaymentWebhookEvent::STATE_PROCESSED)
                ->run() === 1
        );
    }

    /** Record the outcome. Never throws: the money is already decided. */
    public function finish(int $id, WebhookOutcome $outcome): void
    {
        $state = match ($outcome->status) {
            OutcomeStatus::Rejected => PaymentWebhookEvent::STATE_REJECTED,
            OutcomeStatus::Retry => PaymentWebhookEvent::STATE_FAILED,
            default => PaymentWebhookEvent::STATE_PROCESSED,
        };

        try {
            db()->update(
                self::TABLE,
                [
                    'state' => $state,
                    'reason' => self::cut($outcome->reason, 191),
                    'processed_at' => new DateTimeImmutable(),
                ],
                ['id' => $id],
            )->run();
        } catch (Throwable $e) {
            logs()->error('payments.journal.finish_failed', ['id' => $id, 'error' => $e::class]);
        }
    }

    /**
     * A notification that produced no event (refused, irrelevant, or handled by a
     * legacy driver): a trail row without a key. Never throws.
     *
     * @param array<string, string> $http masked request columns
     */
    public function note(string $gatewayId, string $origin, string $state, ?string $reason, array $http = []): void
    {
        $now = new DateTimeImmutable();

        try {
            db()
                ->insert(self::TABLE)
                ->values([
                    'gateway' => substr($gatewayId, 0, 32),
                    'origin' => substr($origin, 0, 12),
                    'state' => $state,
                    'reason' => self::cut($reason, 191),
                    'received_at' => $now,
                    'processed_at' => $now,
                ] + $http)
                ->run();
        } catch (Throwable $e) {
            logs()->error('payments.journal.note_failed', ['gateway' => $gatewayId, 'error' => $e::class]);
        }
    }

    /**
     * The event a journal row recorded, for a replay. Null when the row holds no
     * verified event, or when its columns no longer rebuild the same key (a value
     * was cut to fit its column) — such a row cannot claim itself again.
     *
     * @param array<string, mixed> $row columns of one journal row
     */
    public static function restore(array $row): ?GatewayEvent
    {
        $type = GatewayEventType::tryFrom((string) ( $row['type'] ?? '' ));
        $key = (string) ( $row['event_key'] ?? '' );
        if ($type === null || $key === '') {
            return null;
        }

        $tx = isset($row['transaction_id']) ? (string) $row['transaction_id'] : null;
        $external = isset($row['external_id']) ? (string) $row['external_id'] : null;
        $eventId = isset($row['event_id']) ? (string) $row['event_id'] : null;
        $reason = (string) ( $row['event_reason'] ?? '' );
        $minor = isset($row['amount_minor']) ? (int) $row['amount_minor'] : null;
        $currency = isset($row['currency']) ? (string) $row['currency'] : null;
        $money = $minor !== null && $currency !== null ? Money::ofMinor($minor, $currency) : null;
        // Without a currency the column holds major units x100 of a bare number.
        $amount = $money ?? ( $minor !== null ? Minor::decimal($minor) : null );

        try {
            $event = match (true) {
                $type === GatewayEventType::Paid && $amount !== null => GatewayEvent::paid(
                    $tx,
                    $amount,
                    $eventId,
                    $external,
                ),
                $type === GatewayEventType::Failed => GatewayEvent::failed($tx, $reason, $eventId, $external),
                $type === GatewayEventType::Pending => GatewayEvent::pending($tx, $eventId, $external),
                $type === GatewayEventType::Refund && (bool) ( $row['cumulative'] ?? false ) && $money !== null
                    => GatewayEvent::refundedTotal($tx, $money, $external, $reason),
                $type === GatewayEventType::Refund => GatewayEvent::refund(
                    $tx,
                    $money,
                    (string) $eventId,
                    $external,
                    $reason,
                ),
                $type === GatewayEventType::DisputeOpened => GatewayEvent::disputeOpened(
                    $tx,
                    (string) $eventId,
                    $external,
                    $reason,
                ),
                $type === GatewayEventType::DisputeWon => GatewayEvent::disputeWon($tx, (string) $eventId, $external),
                $type === GatewayEventType::DisputeLost => GatewayEvent::disputeLost(
                    $tx,
                    (string) $eventId,
                    $external,
                    $reason,
                ),
                default => null,
            };
        } catch (InvalidArgumentException) {
            return null;
        }

        return $event !== null && hash_equals($key, self::key($event)) ? $event : null;
    }

    /**
     * The gateway's event id is scoped by type and invoice: a driver may reuse one id
     * for several states of a payment, and a cumulative refund id (`total:<n>`) repeats
     * across invoices. Without an id the event's own content is the key.
     */
    public static function key(GatewayEvent $event): string
    {
        $identity = $event->eventId !== null ? ['id', $event->eventId] : ['content', ...self::amount($event)];

        return hash(
            'sha256',
            (string) json_encode([
                $event->type->value,
                $event->transactionId,
                $event->externalId,
                ...$identity,
            ]),
        );
    }

    /** @return array{0: ?int, 1: ?string} */
    private static function amount(GatewayEvent $event): array
    {
        $amount = $event->amount;

        return match (true) {
            $amount instanceof Money => [$amount->minor, $amount->currency],
            is_string($amount) => [WalletLedger::minor($amount), null],
            default => [null, null],
        };
    }

    private static function cut(?string $value, int $length): ?string
    {
        return $value === null ? null : mb_strcut(mb_scrub($value, 'UTF-8'), 0, $length, 'UTF-8');
    }
}
