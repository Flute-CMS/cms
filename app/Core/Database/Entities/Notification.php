<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\BelongsTo;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use Cycle\ORM\Entity\Behavior;

#[Entity]
#[Table(indexes: [
    new Index(columns: ['user_id', 'viewed']),
    new Index(columns: ['user_id', 'created_at']),
    new Index(columns: ['viewed', 'created_at']),
])]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
#[Behavior\UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class Notification extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'text', nullable: true)]
    public ?string $icon = null;

    #[Column(type: 'string', nullable: true)]
    public ?string $url = null;

    #[Column(type: 'string')]
    public string $title;

    #[Column(type: 'text')]
    public string $content;

    #[Column(type: 'string')]
    public string $type;

    /** @var array<string, mixed>|null Decoded transparently by the JSON typecast. */
    #[Column(type: 'text', nullable: true, typecast: 'json')]
    public ?array $extra_data = null;

    #[Column(type: 'boolean', default: false)]
    public bool $viewed = false;

    #[Column(type: 'datetime')]
    public \DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    public ?\DateTimeImmutable $updatedAt = null;

    // Reference only, like AuditLog::$actor: a cascade would write the recipient's stale relations back.
    #[BelongsTo(target: 'User', nullable: false, cascade: false)]
    public User $user;

    /** @return array<string, mixed>|null */
    public function getExtraData(): ?array
    {
        return $this->extra_data;
    }

    /** @param array<string, mixed>|null $data */
    public function setExtraData(?array $data): void
    {
        $this->extra_data = $data ?: null;
    }
}
