<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use DateTimeImmutable;

/**
 * Journal of player merges: the snapshot (loser row fields + the moved identity ids) makes unmerge possible, so the service writes it inside the merge transaction.
 */
#[Entity(table: 'player_merges')]
#[Table(indexes: [
    new Index(columns: ['winner_id']),
])]
class PlayerMerge extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'integer')]
    public int $winnerId;

    #[Column(type: 'integer')]
    public int $loserId;

    /** @var array<string,mixed> {loser: {name, created_at, last_seen_at}, identity_ids: list<int>} */
    #[Column(type: 'json', typecast: 'json')]
    public array $snapshot = [];

    #[Column(type: 'integer', nullable: true)]
    public ?int $actorId = null;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $undoneAt = null;

    public function __construct()
    {
        $this->createdAt = new DateTimeImmutable();
    }
}
