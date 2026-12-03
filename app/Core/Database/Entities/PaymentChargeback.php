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
 * One row per disputed invoice. While unresolved (resolvedAt null), spending and transfers are refused.
 * A debit that left a debt keeps the row unresolved; a top-up back to >= 0 resolves it.
 * `status` tracks the dispute: opened → won | lost. Each PSP event is deduped in PaymentReversalRecord.
 */
#[Entity(table: 'payment_chargebacks')]
#[Table(indexes: [
    new Index(columns: ['invoice_id'], unique: true),
    new Index(columns: ['user_id', 'resolved_at']),
])]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
class PaymentChargeback extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[BelongsTo(target: 'User', nullable: false)]
    public User $user;

    #[BelongsTo(target: 'PaymentInvoice', nullable: false)]
    public PaymentInvoice $invoice;

    /** Amount debited from the balance (what the invoice had credited). */
    #[Column(type: 'decimal(10,2)')]
    public float $amount;

    #[Column(type: 'string(255)', default: '')]
    public string $reason = '';

    public const STATUS_OPENED = 'opened';
    public const STATUS_WON = 'won';
    public const STATUS_LOST = 'lost';

    /** Dispute state: opened → won | lost. A plain chargeback is `lost` right away. */
    #[Column(type: 'string(16)', default: 'lost')]
    public string $status = self::STATUS_LOST;

    /** The balance currently carries this dispute's debit (`amount`). */
    #[Column(type: 'boolean', default: false)]
    public bool $debited = false;

    /** The chargeback also banned the account (lk.chargeback_auto_ban). */
    #[Column(type: 'boolean', default: false)]
    public bool $banned = false;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $resolvedAt = null;

    #[BelongsTo(target: 'User', nullable: true, fkAction: 'SET NULL')]
    public ?User $resolvedBy = null;
}
