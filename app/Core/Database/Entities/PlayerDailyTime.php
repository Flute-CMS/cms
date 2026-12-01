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
 * Seconds a player spent on a server during one site-timezone calendar day; sessions counts those started that day.
 */
#[Entity(table: 'player_daily_time')]
#[Table(indexes: [
    new Index(columns: ['player_id', 'server_id', 'day'], unique: true),
    new Index(columns: ['day', 'server_id', 'seconds']),
    new Index(columns: ['day']),
])]
class PlayerDailyTime extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'integer')]
    public int $player_id;

    #[Column(type: 'integer')]
    public int $server_id;

    #[Column(type: 'date')]
    public DateTimeImmutable $day;

    #[Column(type: 'integer', default: 0)]
    public int $seconds = 0;

    #[Column(type: 'integer', default: 0)]
    public int $sessions = 0;
}
