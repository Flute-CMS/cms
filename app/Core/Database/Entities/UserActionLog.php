<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\BelongsTo;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use Cycle\ORM\Entity\Behavior;
use DateTimeImmutable;

#[Entity]
#[Table(indexes: [
    new Index(columns: ['user_id', 'created_at']),
    new Index(columns: ['action']),
    new Index(columns: ['level']),
])]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
class UserActionLog extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[BelongsTo(target: User::class, nullable: true)]
    public ?User $user = null;

    #[Column(type: 'string')]
    public string $action;

    #[Column(type: 'string', nullable: true)]
    public ?string $message = null;

    /** @var array<string, mixed>|null Decoded transparently by the JSON typecast. */
    #[Column(type: 'json', nullable: true, typecast: 'json')]
    public ?array $data = null;

    #[Column(type: 'string', nullable: true)]
    public ?string $level = null;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $createdAt;

    /**
     * @return array<string, mixed>|null
     */
    public function getData(): ?array
    {
        return $this->data;
    }

    /**
     * @param array<string, mixed>|null $data
     */
    public function setData(?array $data): void
    {
        $this->data = $data ?: null;
    }

    public function __construct()
    {
        $this->createdAt = new DateTimeImmutable();
    }
}
