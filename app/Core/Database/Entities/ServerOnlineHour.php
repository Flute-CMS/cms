<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use DateTimeImmutable;

/**
 * One hour of a server's online count: peak and running sum, so average = total / samples.
 */
#[Entity(table: 'server_online_hours')]
#[Table(indexes: [
    new Index(columns: ['server_id', 'hour_start'], unique: true),
    new Index(columns: ['hour_start']),
])]
class ServerOnlineHour extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'integer')]
    public int $server_id;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $hour_start;

    #[Column(type: 'integer', default: 0)]
    public int $peak = 0;

    #[Column(type: 'integer', default: 0)]
    public int $total = 0;

    #[Column(type: 'integer', default: 0)]
    public int $samples = 0;
}
