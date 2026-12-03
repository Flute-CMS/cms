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
 * One purchase paid from the balance; the unique (source, reference) index is its idempotency key.
 * refundedAmount keeps refunds within what was charged.
 */
#[Entity(table: 'balance_purchases')]
#[Table(indexes: [
    new Index(columns: ['source', 'reference'], unique: true),
])]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
class PurchaseRecord extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[BelongsTo(target: 'User', nullable: false)]
    public User $user;

    #[Column(type: 'string(64)')]
    public string $source;

    #[Column(type: 'string(191)')]
    public string $reference;

    /** What was charged, balance units. */
    #[Column(type: 'decimal(10,2)')]
    public float $amount;

    /** `balance_histories.id` of the debit. */
    #[Column(type: 'integer')]
    public int $ledgerId;

    /** `balance_histories.id` of the refund. */
    #[Column(type: 'integer', nullable: true)]
    public ?int $refundLedgerId = null;

    /** Returned so far, balance units; equals `amount` once `refundedAt` is set. */
    #[Column(type: 'decimal(10,2)', default: 0)]
    public float $refundedAmount = 0.0;

    /** Set when nothing is left to return. */
    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $refundedAt = null;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $createdAt;
}
