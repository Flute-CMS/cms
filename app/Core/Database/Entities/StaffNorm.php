<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use Cycle\ORM\Entity\Behavior;
use DateTimeImmutable;

/** What a staff group on a server must reach in a period, and what follows. */
#[Entity(table: 'staff_norms')]
#[Table(indexes: [new Index(columns: ['group_key', 'server_id'], unique: true)])]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
#[Behavior\UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class StaffNorm extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    /** null = any group. Stored as '' so the unique index holds; read through {@see group()}. */
    #[Column(type: 'string', name: 'group_key', size: 64, default: '')]
    public string $groupKey = '';

    /** 0 = every server. */
    #[Column(type: 'integer', name: 'server_id', default: 0)]
    public int $serverId = 0;

    /** @var list<array{metric: string, op: string, value: float, per?: string}> */
    #[Column(type: 'json', typecast: 'json')]
    public array $conditions = [];

    #[Column(type: 'decimal(10,2)', nullable: true)]
    public ?float $reward = null;

    #[Column(type: 'boolean', name: 'warn_on_fail', default: true)]
    public bool $warnOnFail = true;

    #[Column(type: 'boolean', name: 'is_active', default: true)]
    public bool $isActive = true;

    #[Column(type: 'datetime', name: 'created_at')]
    public DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', name: 'updated_at', nullable: true)]
    public ?DateTimeImmutable $updatedAt = null;
}
