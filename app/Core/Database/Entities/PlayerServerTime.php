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
 * Lifetime total of a player on one server; never trimmed by retention.
 */
#[Entity(table: 'player_server_time')]
#[Table(indexes: [
    new Index(columns: ['player_id', 'server_id'], unique: true),
    new Index(columns: ['server_id', 'seconds']),
])]
class PlayerServerTime extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'integer')]
    public int $player_id;

    #[Column(type: 'integer')]
    public int $server_id;

    #[Column(type: 'bigInteger', default: 0)]
    public int $seconds = 0;

    #[Column(type: 'integer', default: 0)]
    public int $sessions = 0;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $firstSeenAt;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $lastSeenAt;
}
