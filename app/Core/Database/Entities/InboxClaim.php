<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use DateTimeImmutable;

/**
 * Who is working a moderation queue record now. The unique index decides when two moderators take it at once.
 */
#[Entity(table: 'inbox_claims')]
#[Table(indexes: [
    new Index(columns: ['source', 'item_id'], unique: true),
    new Index(columns: ['user_id']),
])]
class InboxClaim extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string', size: 64)]
    public string $source;

    #[Column(type: 'string', size: 128)]
    public string $item_id;

    #[Column(type: 'integer')]
    public int $user_id;

    #[Column(type: 'datetime', name: 'claimed_at')]
    public DateTimeImmutable $claimedAt;

    #[Column(type: 'datetime', name: 'touched_at')]
    public DateTimeImmutable $touchedAt;
}
