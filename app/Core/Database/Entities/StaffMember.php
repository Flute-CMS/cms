<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use DateTimeImmutable;

/**
 * When an account got and lost a staff role; newcomers and people who left mid-period are not rated.
 * Someone already on staff when the feature arrived has no row and is rated in full.
 */
#[Entity(table: 'staff_members')]
#[Table(indexes: [new Index(columns: ['user_id'], unique: true)])]
class StaffMember extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'integer', name: 'user_id')]
    public int $userId;

    #[Column(type: 'datetime', name: 'joined_at', nullable: true)]
    public ?DateTimeImmutable $joinedAt = null;

    #[Column(type: 'datetime', name: 'left_at', nullable: true)]
    public ?DateTimeImmutable $leftAt = null;
}
