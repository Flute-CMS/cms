<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\BelongsTo;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use Cycle\ORM\Entity\Behavior;
use DateTimeImmutable;

/**
 * One applied refund or dispute event of an invoice; the unique (invoice, event) index makes each PSP event idempotent.
 * `balanceDelta` sums to what reversals have done to the balance for this invoice.
 */
#[Entity(table: 'payment_reversals')]
#[Table(indexes: [
    new Index(columns: ['invoice_id', 'event_id'], unique: true),
])]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
class PaymentReversalRecord extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[BelongsTo(target: 'PaymentInvoice', nullable: false)]
    public PaymentInvoice $invoice;

    /** {@see \Flute\Core\Modules\Payments\Enums\PaymentReversalType} value. */
    #[Column(type: 'string(20)')]
    public string $type;

    #[Column(type: 'string(191)')]
    public string $eventId;

    /** Refunded amount in the invoice currency, in units of 10^-gatewayAmountPlaces (refunds only). */
    #[Column(type: 'bigInteger', nullable: true)]
    public ?int $gatewayAmountMinor = null;

    /** Decimals of gatewayAmountMinor; null on rows written before it was kept, which are ×100. */
    #[Column(type: 'tinyInteger', nullable: true)]
    public ?int $gatewayAmountPlaces = null;

    /** Signed change applied to the user's balance, site currency. */
    #[Column(type: 'decimal(10,2)', default: 0)]
    public float $balanceDelta = 0.0;

    #[Column(type: 'string(255)', default: '')]
    public string $reason = '';

    #[BelongsTo(target: 'User', nullable: true, fkAction: 'SET NULL')]
    public ?User $actor = null;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $createdAt;
}
