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
 * One uninterrupted stay of a player on a server; open while endedAt is null.
 */
#[Entity(table: 'player_sessions')]
#[Table(indexes: [
    new Index(columns: ['server_id', 'ended_at']),
    new Index(columns: ['player_id', 'started_at']),
    new Index(columns: ['ended_at']),
    new Index(columns: ['server_id', 'identity_type', 'identity_value', 'started_at'], unique: true),
])]
class PlayerSession extends ActiveRecord
{
    public const SOURCE_SYNC = 'sync';
    public const SOURCE_EVENT = 'event';

    public const REASON_QUIT = 'quit';
    public const REASON_SYNC = 'sync';
    public const REASON_STALE = 'stale';
    public const REASON_MERGE = 'merge';

    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'integer')]
    public int $player_id;

    #[Column(type: 'integer')]
    public int $server_id;

    #[Column(type: 'string(32)')]
    public string $identity_type;

    #[Column(type: 'string(64)')]
    public string $identity_value;

    #[Column(type: 'string(64)', nullable: true)]
    public ?string $name = null;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $startedAt;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $lastSeenAt;

    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $endedAt = null;

    #[Column(type: 'integer', default: 0)]
    public int $seconds = 0;

    #[Column(type: 'string(8)', default: 'sync')]
    public string $source = self::SOURCE_SYNC;
}
