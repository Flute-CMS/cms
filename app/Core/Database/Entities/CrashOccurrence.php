<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\BelongsTo;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use DateTimeImmutable;

/**
 * A single occurrence of a CrashGroup: the scrubbed payload, capped per group and pruned by age.
 */
#[Entity]
#[Table(indexes: [
    new Index(columns: ['group_id', 'created_at']),
])]
class CrashOccurrence extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[BelongsTo(target: CrashGroup::class)]
    public ?CrashGroup $group = null;

    /** @var array<string,mixed>|null Decoded transparently by the JSON typecast. */
    #[Column(type: 'json', nullable: true, typecast: 'json')]
    public ?array $payload = null;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new DateTimeImmutable();
    }
}
