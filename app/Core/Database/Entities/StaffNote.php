<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use DateTimeImmutable;

/**
 * Staff notes about a player or moderation record; never shown to the player.
 * `subject_key` is the player id, or `source:item_id` for a record.
 */
#[Entity(table: 'staff_notes')]
#[Table(indexes: [
    new Index(columns: ['subject_type', 'subject_key', 'created_at']),
])]
class StaffNote extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string', size: 16)]
    public string $subject_type;

    #[Column(type: 'string', size: 200)]
    public string $subject_key;

    #[Column(type: 'integer')]
    public int $author_user_id;

    #[Column(type: 'text')]
    public string $text;

    #[Column(type: 'datetime', name: 'created_at')]
    public DateTimeImmutable $createdAt;
}
