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

/** A reporting period: a draft that can be recounted, then closed for good. */
#[Entity(table: 'staff_periods')]
#[Table(indexes: [
    new Index(columns: ['starts_on', 'ends_on', 'server_id'], unique: true),
    new Index(columns: ['status']),
])]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
class StaffPeriod extends ActiveRecord
{
    public const DRAFT = 'draft';
    public const CLOSED = 'closed';

    #[Column(type: 'primary')]
    public int $id;

    /** Site day, `Y-m-d`. */
    #[Column(type: 'string', name: 'starts_on', size: 10)]
    public string $startsOn;

    /** Site day, inclusive. */
    #[Column(type: 'string', name: 'ends_on', size: 10)]
    public string $endsOn;

    /** 0 = one report over every server. */
    #[Column(type: 'integer', name: 'server_id', default: 0)]
    public int $serverId = 0;

    #[Column(type: 'string', size: 8, default: self::DRAFT)]
    public string $status = self::DRAFT;

    #[Column(type: 'datetime', name: 'computed_at', nullable: true)]
    public ?DateTimeImmutable $computedAt = null;

    #[Column(type: 'integer', name: 'closed_by', nullable: true)]
    public ?int $closedBy = null;

    #[Column(type: 'datetime', name: 'closed_at', nullable: true)]
    public ?DateTimeImmutable $closedAt = null;

    #[Column(type: 'datetime', name: 'created_at')]
    public DateTimeImmutable $createdAt;

    public function isDraft(): bool
    {
        return $this->status === self::DRAFT;
    }
}
