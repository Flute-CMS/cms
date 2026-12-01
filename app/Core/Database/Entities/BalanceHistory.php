<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\BelongsTo;
use Cycle\Annotated\Annotation\Table\Index;
use DateTimeImmutable;
use Flute\Core\Services\BalanceHistoryMeta;

#[Entity]
#[Index(columns: ['user_id', 'created_at'])]
#[Index(columns: ['type'])]
class BalanceHistory extends ActiveRecord
{
    public const TYPE_TOPUP = 'topup';
    public const TYPE_PURCHASE = 'purchase';
    public const TYPE_REFUND = 'refund';
    public const TYPE_ADMIN = 'admin';
    /** User-to-user transfer: negative on the sender, positive on the recipient. */
    public const TYPE_TRANSFER = 'transfer';
    /** Gateway refund / chargeback debit of a previously credited invoice. */
    public const TYPE_CHARGEBACK = 'chargeback';

    #[Column(type: 'primary')]
    public int $id;

    #[BelongsTo(target: 'User', nullable: false)]
    public User $user;

    #[Column(type: 'string', default: 'purchase')]
    public string $type = self::TYPE_PURCHASE;

    /** Positive for credit, negative for debit. */
    #[Column(type: 'decimal(10,2)')]
    public float $amount;

    #[Column(type: 'decimal(10,2)')]
    public float $balanceAfter;

    /** Module or service that initiated the operation (e.g. "shop", "clans", "admin"). */
    #[Column(type: 'string', nullable: true)]
    public ?string $source = null;

    #[Column(type: 'string', nullable: true)]
    public ?string $description = null;

    /**
     * @var array<string, mixed>|null Decoded transparently by the JSON typecast.
     */
    #[Column(type: 'json', nullable: true, typecast: 'json')]
    public ?array $additional = null;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new DateTimeImmutable();
    }

    public function getMeta(): BalanceHistoryMeta
    {
        return BalanceHistoryMeta::fromArray($this->getAdditional());
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getAdditional(): ?array
    {
        if (!$this->additional) {
            return null;
        }

        $additional = [];
        foreach ($this->additional as $key => $value) {
            if (is_string($key)) {
                $additional[$key] = $value;
            }
        }

        return $additional;
    }

    /**
     * @param array<string, mixed>|null $data
     */
    public function setAdditional(?array $data): void
    {
        $this->additional = $data ?: null;
    }

    public function isDebit(): bool
    {
        return $this->amount < 0;
    }

    public function isCredit(): bool
    {
        return $this->amount > 0;
    }
}
