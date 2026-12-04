<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\BelongsTo;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use DateTimeImmutable;

#[Entity]
#[Table(indexes: [
    new Index(columns: ['actor_id', 'created_at']),
    new Index(columns: ['action']),
    new Index(columns: ['entity']),
    new Index(columns: ['entity', 'entity_id']),
    new Index(columns: ['created_at']),
])]
class AuditLog extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    // A reference only: cascading into the actor would write back their loaded relations, and a role or row
    // deleted earlier in the request would be inserted again.
    #[BelongsTo(target: User::class, nullable: true, cascade: false)]
    public ?User $actor = null;

    #[Column(type: 'string')]
    public string $action;

    #[Column(type: 'string')]
    public string $entity;

    #[Column(type: 'string', nullable: true)]
    public ?string $entityId = null;

    /** @var array<string,mixed>|null Decoded transparently by the JSON typecast. */
    #[Column(type: 'json', nullable: true, typecast: 'json')]
    public ?array $payload = null;

    #[Column(type: 'string', nullable: true)]
    public ?string $ip = null;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new DateTimeImmutable();
    }

    /**
     * @return array<string,mixed>|null
     */
    public function getPayload(): ?array
    {
        if (!$this->payload) {
            return null;
        }

        $payload = [];
        foreach ($this->payload as $key => $value) {
            if (is_string($key)) {
                $payload[$key] = $value;
            }
        }

        return $payload;
    }

    /**
     * @param array<string,mixed>|null $payload
     */
    public function setPayload(?array $payload): void
    {
        $this->payload = $payload ?: null;
    }
}
