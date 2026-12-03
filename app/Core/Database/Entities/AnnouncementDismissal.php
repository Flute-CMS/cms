<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use DateTimeImmutable;

/**
 * Per-user dismissal of an announcement (dismiss scope user); hash is the content version, so a changed announcement shows again.
 */
#[Entity(table: 'announcement_dismissals')]
#[Table(indexes: [
    new Index(columns: ['user_id', 'announcement_id'], unique: true),
])]
class AnnouncementDismissal extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'integer')]
    public int $announcement_id;

    #[Column(type: 'integer')]
    public int $user_id;

    #[Column(type: 'string', size: 16)]
    public string $hash;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new DateTimeImmutable();
    }
}
