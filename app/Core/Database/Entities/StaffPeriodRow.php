<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;

/** One staff member in a period: raw numbers, the norm applied (a copy) and the decision. */
#[Entity(table: 'staff_period_rows')]
#[Table(indexes: [
    new Index(columns: ['period_id', 'user_id'], unique: true),
    new Index(columns: ['user_id', 'period_id']),
    new Index(columns: ['player_id']),
])]
class StaffPeriodRow extends ActiveRecord
{
    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const SKIPPED = 'skipped';
    public const DECISIONS = [self::PENDING, self::APPROVED, self::SKIPPED];

    public const NEWCOMER = 'newcomer';
    public const NO_NORM = 'no_norm';
    public const LEFT = 'left';
    public const NO_DATA = 'no_data';

    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'integer', name: 'period_id')]
    public int $periodId;

    /** The staff member's site account: staff are the holders of staff roles. */
    #[Column(type: 'integer', name: 'user_id')]
    public int $userId;

    /** Their game account, when one is linked: time on servers is counted for it. */
    #[Column(type: 'integer', name: 'player_id', nullable: true)]
    public ?int $playerId = null;

    #[Column(type: 'string', name: 'group_key', size: 64, default: '')]
    public string $groupKey = '';

    /** @var array<string, int|null> metric key => value; null = the metric had no data */
    #[Column(type: 'json', typecast: 'json')]
    public array $values = [];

    /** @var array<string, mixed>|null */
    #[Column(type: 'json', nullable: true, typecast: 'json')]
    public ?array $norm = null;

    #[Column(type: 'boolean', name: 'norm_met', nullable: true)]
    public ?bool $normMet = null;

    #[Column(type: 'string', name: 'skip_reason', size: 16, nullable: true)]
    public ?string $skipReason = null;

    #[Column(type: 'decimal(10,2)', nullable: true)]
    public ?float $reward = null;

    #[Column(type: 'boolean', default: false)]
    public bool $warn = false;

    #[Column(type: 'string', size: 8, default: self::PENDING)]
    public string $decision = self::PENDING;

    #[Column(type: 'string', size: 255, nullable: true)]
    public ?string $comment = null;

    #[Column(type: 'integer', name: 'decided_by', nullable: true)]
    public ?int $decidedBy = null;
}
