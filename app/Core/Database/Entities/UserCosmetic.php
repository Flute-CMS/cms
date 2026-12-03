<?php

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
 * A cosmetic a user owns (bought or granted); the unique index is the double-purchase guard.
 */
#[Entity(table: 'user_cosmetics')]
#[Table(indexes: [
    new Index(columns: ['user_id', 'kind', 'item_id'], unique: true),
    new Index(columns: ['kind', 'item_id']),
    new Index(columns: ['expires_at']),
])]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
class UserCosmetic extends ActiveRecord
{
    public const SOURCE_PURCHASE = 'purchase';
    public const SOURCE_GRANT = 'grant';
    public const SOURCE_FREE = 'free';

    #[Column(type: 'primary')]
    public int $id;

    #[BelongsTo(target: 'User', nullable: false)]
    public User $user;

    /** {@see \Flute\Core\Enums\CosmeticKind} value. */
    #[Column(type: 'string(32)')]
    public string $kind;

    #[Column(type: 'integer')]
    public int $itemId;

    #[Column(type: 'enum(purchase,grant,free)', default: 'grant')]
    public string $source = self::SOURCE_GRANT;

    #[Column(type: 'decimal(10,2)', default: 0)]
    public float $pricePaid = 0.0;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $createdAt;

    /** Time-limited ownership: null = forever. Lapsed rows are removed by the `core.grants` task. */
    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $expiresAt = null;

    /** When the "expires soon" notice went out for the current period; renewing clears it. */
    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $warnedAt = null;
}
