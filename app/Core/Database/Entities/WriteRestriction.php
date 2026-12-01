<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use DateTimeImmutable;

/**
 * Blocks writing in `scope` (* = everywhere) until `until` (null = no end) or until lifted.
 * `origin` is an opaque reference to the cause (`report:15`), set by the calling place, never by the moderator.
 */
#[Entity(table: 'user_write_restrictions')]
#[Table(indexes: [
    new Index(columns: ['user_id', 'kind', 'lifted_at', 'until']),
    new Index(columns: ['origin']),
    new Index(columns: ['created_by', 'created_at']),
    new Index(columns: ['lifted_at', 'until']),
])]
// What profiles keep about the account is renewed on every change (UserData).
#[\Cycle\ORM\Entity\Behavior\Hook(callable: [\Flute\Core\Support\UserData::class, 'onEntity'], events: [
    \Cycle\ORM\Entity\Behavior\Event\Mapper\Command\OnCreate::class,
    \Cycle\ORM\Entity\Behavior\Event\Mapper\Command\OnUpdate::class,
    \Cycle\ORM\Entity\Behavior\Event\Mapper\Command\OnDelete::class,
])]
class WriteRestriction extends ActiveRecord
{
    public const KIND_RESTRICTION = 'restriction';

    public const ANY_SCOPE = '*';

    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'integer', name: 'user_id')]
    public int $userId;

    #[Column(type: 'string', size: 48)]
    public string $scope = self::ANY_SCOPE;

    #[Column(type: 'string', size: 16, default: self::KIND_RESTRICTION)]
    public string $kind = self::KIND_RESTRICTION;

    #[Column(type: 'text')]
    public string $reason = '';

    #[Column(type: 'string', name: 'reason_url', size: 255, nullable: true)]
    public ?string $reasonUrl = null;

    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $until = null;

    #[Column(type: 'integer', name: 'created_by', nullable: true)]
    public ?int $createdBy = null;

    #[Column(type: 'string', size: 64, nullable: true)]
    public ?string $origin = null;

    #[Column(type: 'datetime', name: 'lifted_at', nullable: true)]
    public ?DateTimeImmutable $liftedAt = null;

    #[Column(type: 'integer', name: 'lifted_by', nullable: true)]
    public ?int $liftedBy = null;

    #[Column(type: 'string', name: 'lift_reason', size: 255, nullable: true)]
    public ?string $liftReason = null;

    #[Column(type: 'datetime', name: 'created_at')]
    public DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new DateTimeImmutable();
    }

    public function isActive(?DateTimeImmutable $now = null): bool
    {
        return (
            $this->liftedAt === null
            && ( $this->until === null || $this->until > ( $now ?? new DateTimeImmutable() ) )
        );
    }
}
