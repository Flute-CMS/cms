<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use DateTimeImmutable;

/**
 * Dead-letter row: an exhausted-retry job kept (payload + last error) instead of lost.
 */
#[Entity(table: 'dead_letter_jobs')]
#[Table(indexes: [
    new Index(columns: ['failed_at']),
])]
class DeadLetterJob extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $type;

    /** @var array<string,mixed>|null Decoded transparently by the JSON typecast. */
    #[Column(type: 'json', typecast: 'json')]
    public ?array $payload = null;

    #[Column(type: 'integer', default: 0)]
    public int $attempts = 0;

    #[Column(type: 'text', nullable: true)]
    public ?string $lastError = null;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $failedAt;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->failedAt = new DateTimeImmutable();
        $this->createdAt = new DateTimeImmutable();
    }
}
