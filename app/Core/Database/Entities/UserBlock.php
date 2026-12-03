<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\ActiveRecord\Query\ActiveQuery;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\BelongsTo;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;

#[Entity]
#[Table(indexes: [
    new Index(columns: ['user_id', 'isActive']),
    new Index(columns: ['blockedBy_id']),
])]
// What profiles keep about the account is renewed on every change (UserData).
#[\Cycle\ORM\Entity\Behavior\Hook(callable: [\Flute\Core\Support\UserData::class, 'onEntity'], events: [
    \Cycle\ORM\Entity\Behavior\Event\Mapper\Command\OnCreate::class,
    \Cycle\ORM\Entity\Behavior\Event\Mapper\Command\OnUpdate::class,
    \Cycle\ORM\Entity\Behavior\Event\Mapper\Command\OnDelete::class,
])]
class UserBlock extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[BelongsTo(target: 'User', nullable: false)]
    public User $user;

    #[BelongsTo(target: 'User', nullable: false)]
    public User $blockedBy;

    #[Column(type: 'string')]
    public string $reason;

    #[Column(type: 'datetime')]
    public \DateTimeImmutable $blockedFrom;

    #[Column(type: 'datetime', nullable: true)]
    public ?\DateTimeImmutable $blockedUntil = null;

    #[Column(type: 'boolean', default: true)]
    public bool $isActive = true;

    public function __construct()
    {
        $this->blockedFrom = new \DateTimeImmutable();
    }

    /** Blocks in force now: the rule {@see User::isBlocked()} applies to loaded rows. */
    public static function inForce(): ActiveQuery
    {
        return self::query()
            ->where('isActive', true)
            ->where(static function ($query): void {
                $query->where('blockedUntil', null)->orWhere('blockedUntil', '>', new \DateTimeImmutable());
            });
    }
}
