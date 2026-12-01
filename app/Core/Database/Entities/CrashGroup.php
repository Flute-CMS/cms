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
 * Aggregated crash group: one row per distinct error fingerprint, built in with no external DSN.
 */
#[Entity]
#[Table(indexes: [
    new Index(columns: ['fingerprint'], unique: true),
    new Index(columns: ['last_seen']),
    new Index(columns: ['resolved_at']),
])]
class CrashGroup extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $fingerprint;

    #[Column(type: 'string')]
    public string $exceptionClass;

    #[Column(type: 'text')]
    public string $message;

    #[Column(type: 'string', nullable: true)]
    public ?string $file = null;

    #[Column(type: 'integer', nullable: true)]
    public ?int $line = null;

    #[Column(type: 'string')]
    public string $source = 'unknown';

    #[Column(type: 'integer')]
    public int $count = 0;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $firstSeen;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $lastSeen;

    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $resolvedAt = null;

    public function __construct()
    {
        $this->firstSeen = new DateTimeImmutable();
        $this->lastSeen = new DateTimeImmutable();
    }
}
