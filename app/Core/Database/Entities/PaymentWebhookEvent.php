<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use DateTimeImmutable;

/**
 * One received gateway notification: the dedupe key of a verified event and what was done with it; headers and body are stored masked.
 */
#[Entity(table: 'payment_webhook_events')]
#[Table(indexes: [
    new Index(columns: ['gateway', 'event_key'], unique: true),
    new Index(columns: ['gateway', 'received_at']),
    new Index(columns: ['transaction_id']),
    new Index(columns: ['state', 'received_at']),
])]
class PaymentWebhookEvent extends ActiveRecord
{
    public const STATE_PROCESSING = 'processing';
    public const STATE_PROCESSED = 'processed';
    public const STATE_FAILED = 'failed';
    public const STATE_REJECTED = 'rejected';
    public const STATE_IGNORED = 'ignored';

    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string(32)')]
    public string $gateway;

    /** Dedupe key of a verified event; null for a notification that produced no event. */
    #[Column(type: 'string(128)', nullable: true)]
    public ?string $eventKey = null;

    /** The gateway's own id of the event, when the driver reported one. */
    #[Column(type: 'string(128)', nullable: true)]
    public ?string $eventId = null;

    /** webhook | return | poll | refund | replay | legacy */
    #[Column(type: 'string(12)')]
    public string $origin;

    /** {@see \Flute\Core\Modules\Payments\Gateway\GatewayEventType} value. */
    #[Column(type: 'string(20)', nullable: true)]
    public ?string $type = null;

    #[Column(type: 'string(64)', nullable: true)]
    public ?string $transactionId = null;

    #[Column(type: 'string(128)', nullable: true)]
    public ?string $externalId = null;

    /**
     * With `currency`: ISO minor units of that currency. Without it the notification
     * carried a bare number — major units of the invoice currency ×100.
     */
    #[Column(type: 'bigInteger', nullable: true)]
    public ?int $amountMinor = null;

    #[Column(type: 'string(3)', nullable: true)]
    public ?string $currency = null;

    /** The refund amount is the running total of all refunds of the invoice. */
    #[Column(type: 'boolean', nullable: true)]
    public ?bool $cumulative = null;

    /** What the gateway said about the event (decline or dispute reason); `reason` is our outcome. */
    #[Column(type: 'string(255)', nullable: true)]
    public ?string $eventReason = null;

    #[Column(type: 'string(12)')]
    public string $state;

    #[Column(type: 'string(191)', nullable: true)]
    public ?string $reason = null;

    #[Column(type: 'string(4)', nullable: true)]
    public ?string $httpMethod = null;

    #[Column(type: 'string(45)', nullable: true)]
    public ?string $ip = null;

    #[Column(type: 'text', nullable: true)]
    public ?string $headers = null;

    #[Column(type: 'text', nullable: true)]
    public ?string $body = null;

    /** How many times the gateway delivered this event. */
    #[Column(type: 'integer', default: 1)]
    public int $attempts = 1;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $receivedAt;

    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $processedAt = null;
}
