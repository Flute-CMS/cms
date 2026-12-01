<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use DateTimeImmutable;

/** One user's reaction on any object with a declared reaction set. */
#[Entity(table: 'reactions')]
#[Table(indexes: [
    new Index(columns: ['subject_type', 'subject_id', 'user_id', 'key'], unique: true),
    new Index(columns: ['subject_type', 'subject_id', 'key']),
    new Index(columns: ['user_id']),
])]
class Reaction extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string', name: 'subject_type', size: 48)]
    public string $subjectType;

    #[Column(type: 'string', name: 'subject_id', size: 64)]
    public string $subjectId;

    #[Column(type: 'integer', name: 'user_id')]
    public int $userId;

    #[Column(type: 'string', size: 32)]
    public string $key;

    #[Column(type: 'datetime', name: 'created_at')]
    public DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new DateTimeImmutable();
    }
}
