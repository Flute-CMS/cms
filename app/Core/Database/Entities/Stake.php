<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use DateTimeImmutable;

#[Entity(table: 'stakes')]
#[Table(indexes: [
    new Index(columns: ['source', 'source_ref'], unique: true),
    new Index(columns: ['source', 'group_ref']),
    new Index(columns: ['status', 'expires_at']),
    new Index(columns: ['purse', 'owner_id', 'status']),
])]
class Stake extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string', size: 32)]
    public string $purse;

    #[Column(type: 'integer', name: 'owner_id')]
    public int $ownerId;

    #[Column(type: 'bigInteger')]
    public int $amount;

    #[Column(type: 'bigInteger', default: 0)]
    public int $payout = 0;

    #[Column(type: 'enum(held,released,settled,expired)', default: 'held')]
    public string $status = 'held';

    #[Column(type: 'string', size: 32)]
    public string $source;

    #[Column(type: 'string', name: 'source_ref', size: 96)]
    public string $sourceRef;

    #[Column(type: 'string', name: 'group_ref', size: 96)]
    public string $groupRef;

    #[Column(type: 'string', size: 255, nullable: true)]
    public ?string $reason = null;

    #[Column(type: 'datetime', name: 'expires_at')]
    public DateTimeImmutable $expiresAt;

    #[Column(type: 'datetime', name: 'created_at')]
    public DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', name: 'settled_at', nullable: true)]
    public ?DateTimeImmutable $settledAt = null;

    public function __construct()
    {
        $this->createdAt = new DateTimeImmutable();
        $this->expiresAt = new DateTimeImmutable();
    }
}
