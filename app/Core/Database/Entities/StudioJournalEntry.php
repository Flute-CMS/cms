<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;

/**
 * The draft a Studio layer or document had at one revision; undo goes back to it.
 */
#[Entity(table: 'studio_journal')]
#[Table(indexes: [
    new Index(columns: ['layer', 'revision'], unique: true),
    new Index(columns: ['created_at']),
])]
class StudioJournalEntry extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    /** A site layer (`theme`, `css`…) or a document (`page.<id>`, `zone.<name>`). */
    #[Column(type: 'string', size: 191)]
    public string $layer = '';

    #[Column(type: 'integer')]
    public int $revision = 0;

    /** JSON of the draft (an array, or a string for string layers). */
    #[Column(type: 'longText')]
    public string $draft = '';

    #[Column(type: 'datetime')]
    public \DateTimeImmutable $createdAt;
}
