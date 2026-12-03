<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\BelongsTo;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use Cycle\ORM\Entity\Behavior;

#[Entity]
#[Table(indexes: [
    new Index(columns: ['is_paid', 'created_at']),
    new Index(columns: ['is_paid', 'paid_at']),
    new Index(columns: ['created_at']),
    new Index(columns: ['user_id']),
    new Index(columns: ['payer_id']),
    new Index(columns: ['transaction_id'], unique: true),
    new Index(columns: ['gateway', 'external_id']),
    new Index(columns: ['status', 'expires_at']),
])]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
#[Behavior\UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class PaymentInvoice extends ActiveRecord
{
    #[BelongsTo(target: 'User')]
    public User $user;

    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $gateway;

    #[Column(type: 'string')]
    public string $transactionId;

    /** Balance units the invoice credits, before bonuses. */
    #[Column(type: 'decimal(10,2)')]
    public float $amount;

    /** What the payer entered, in the invoice currency. */
    #[Column(type: 'decimal(10,2)')]
    public float $originalAmount;

    /** The currency's rate when the invoice was created; null without a currency. */
    #[Column(type: 'decimal(18,8)', nullable: true)]
    public ?float $exchangeRate = null;

    /** What the payment put on the balance, bonuses included; null until paid. */
    #[Column(type: 'decimal(10,2)', nullable: true)]
    public ?float $creditedAmount = null;

    #[BelongsTo(target: 'PromoCode', nullable: true, fkAction: 'SET NULL')]
    public ?PromoCode $promoCode;

    #[BelongsTo(target: 'Currency', nullable: true, fkAction: 'SET NULL')]
    public ?Currency $currency;

    /** Who paid. `$user` is the credited account; null payer = a guest paid for `$user`. */
    #[BelongsTo(target: 'User', nullable: true, innerKey: 'payer_id', fkAction: 'SET NULL')]
    public ?User $payer = null;

    /** How a guest named the credited account, `<resolver key>:<normalized value>`. */
    #[Column(type: 'string', nullable: true)]
    public ?string $recipientSource = null;

    #[Column(type: 'boolean', default: false)]
    public bool $isPaid;

    /**
     * What `isPaid` cannot say: created | pending | failed | expired | paid. `isPaid`
     * stays the source of truth for "paid"; `paid` is written with it by the creditor.
     */
    #[Column(type: 'string(16)', default: 'created')]
    public string $status = 'created';

    /** The gateway's own id of the payment. */
    #[Column(type: 'string(128)', nullable: true)]
    public ?string $externalId = null;

    #[Column(type: 'datetime', nullable: true)]
    public ?\DateTimeImmutable $expiresAt = null;

    #[Column(type: 'datetime', nullable: true)]
    public ?\DateTimeImmutable $polledAt = null;

    /** @var array<string, mixed>|null Decoded transparently by the JSON typecast. */
    #[Column(type: 'json', nullable: true, typecast: 'json')]
    public ?array $additional = null;

    #[Column(type: 'datetime', nullable: true)]
    public ?\DateTimeImmutable $paidAt = null;

    #[Column(type: 'datetime')]
    public \DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    public ?\DateTimeImmutable $updatedAt = null;

    /** @return array<string, mixed> */
    public function getAdditional(): array
    {
        return $this->additional ?? [];
    }

    /** @param array<string, mixed> $additional */
    public function setAdditional(array $additional): void
    {
        $this->additional = $additional ?: null;
    }
}
