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
 * When an account opened its first session; the unique index decides which of two simultaneous logins was first.
 */
#[Entity(table: 'user_first_logins')]
#[Table(indexes: [
    new Index(columns: ['user_id'], unique: true),
])]
class UserFirstLogin extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'integer')]
    public int $user_id;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $logged_at;
}
