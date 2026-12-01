<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway;

use InvalidArgumentException;

/**
 * A verified gateway event; the invoice is named by our transaction id or the gateway's payment id.
 */
final class GatewayEvent
{
    /**
     * @param Money|string|null $amount a string is an amount in the invoice currency (the notification carries no currency)
     * @param bool $cumulative the refund amount is the running total of all refunds, not this refund alone
     */
    private function __construct(
        public readonly GatewayEventType $type,
        public readonly ?string $transactionId,
        public readonly ?string $externalId,
        public readonly Money|string|null $amount = null,
        public readonly ?string $eventId = null,
        public readonly string $reason = '',
        public readonly bool $cumulative = false,
        public readonly ?string $startId = null,
        public readonly bool $bound = false,
        public readonly ?string $method = null,
    ) {
        if ($this->transactionId === null && $this->externalId === null) {
            throw new InvalidArgumentException('A gateway event must name the invoice or the gateway payment');
        }

        if ($eventId !== null && strlen($eventId) > 128) {
            throw new InvalidArgumentException('eventId must be at most 128 characters');
        }

        if (is_string($amount) && preg_match('/^\d{1,15}(?:[.,]\d+)?$/', $amount) !== 1) {
            throw new InvalidArgumentException('Amount must be a non-negative decimal number');
        }
    }

    /**
     * The id start() recorded for this payment, as the signed payload names it: the event may then report another
     * id of the same payment, and it is refused unless the invoice was started under this one.
     */
    public function startedAs(?string $startId): self
    {
        return $this->with(['startId' => self::blankToNull($startId), 'bound' => true]);
    }

    /** The way to pay the gateway confirms was used: only then do the method's own fee and bonus apply. */
    public function paidVia(?string $method): self
    {
        return $this->with(['method' => self::blankToNull($method)]);
    }

    /** @param array<string, mixed> $changes */
    private function with(array $changes): self
    {
        return new self(...array_merge(get_object_vars($this), $changes));
    }

    public static function paid(
        ?string $transactionId,
        Money|string $amount,
        ?string $eventId = null,
        ?string $externalId = null,
    ): self {
        return self::make(GatewayEventType::Paid, $transactionId, $externalId, $amount, $eventId);
    }

    public static function failed(
        ?string $transactionId,
        string $reason = '',
        ?string $eventId = null,
        ?string $externalId = null,
    ): self {
        return self::make(GatewayEventType::Failed, $transactionId, $externalId, null, $eventId, $reason);
    }

    public static function pending(?string $transactionId, ?string $eventId = null, ?string $externalId = null): self
    {
        return self::make(GatewayEventType::Pending, $transactionId, $externalId, null, $eventId);
    }

    /** One refund with its own id at the gateway. A null amount refunds everything that is left. */
    public static function refund(
        ?string $transactionId,
        ?Money $amount,
        string $eventId,
        ?string $externalId = null,
        string $reason = '',
    ): self {
        return self::make(
            GatewayEventType::Refund,
            $transactionId,
            $externalId,
            $amount,
            self::required($eventId),
            $reason,
        );
    }

    /** The gateway reports the running total of refunds; core applies the difference. */
    public static function refundedTotal(
        ?string $transactionId,
        Money $total,
        ?string $externalId = null,
        string $reason = '',
    ): self {
        return self::make(
            GatewayEventType::Refund,
            $transactionId,
            $externalId,
            $total,
            'total:' . $total->minor,
            $reason,
            true,
        );
    }

    public static function disputeOpened(
        ?string $transactionId,
        string $eventId,
        ?string $externalId = null,
        string $reason = '',
    ): self {
        return self::make(
            GatewayEventType::DisputeOpened,
            $transactionId,
            $externalId,
            null,
            self::required($eventId),
            $reason,
        );
    }

    public static function disputeWon(?string $transactionId, string $eventId, ?string $externalId = null): self
    {
        return self::make(GatewayEventType::DisputeWon, $transactionId, $externalId, null, self::required($eventId));
    }

    public static function disputeLost(
        ?string $transactionId,
        string $eventId,
        ?string $externalId = null,
        string $reason = '',
    ): self {
        return self::make(
            GatewayEventType::DisputeLost,
            $transactionId,
            $externalId,
            null,
            self::required($eventId),
            $reason,
        );
    }

    private static function make(
        GatewayEventType $type,
        ?string $transactionId,
        ?string $externalId,
        Money|string|null $amount = null,
        ?string $eventId = null,
        string $reason = '',
        bool $cumulative = false,
    ): self {
        return new self(
            $type,
            self::blankToNull($transactionId),
            self::blankToNull($externalId),
            is_string($amount) ? trim($amount) : $amount,
            self::blankToNull($eventId),
            $reason,
            $cumulative,
        );
    }

    private static function blankToNull(?string $value): ?string
    {
        $value = $value === null ? '' : trim($value);

        return $value === '' ? null : $value;
    }

    private static function required(string $eventId): string
    {
        if (trim($eventId) === '') {
            throw new InvalidArgumentException('Refund and dispute events need the gateway event id');
        }

        return $eventId;
    }
}
