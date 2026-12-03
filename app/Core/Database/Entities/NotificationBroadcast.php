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

/** Recipients are walked by user id; `lastUserId` is the last id handled, so a resumed run never repeats anyone. */
#[Entity(table: 'notification_broadcasts')]
#[Table(indexes: [
    new Index(columns: ['status', 'scheduled_at']),
])]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
#[Behavior\UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class NotificationBroadcast extends ActiveRecord
{
    public const SCHEDULED = 'scheduled';
    public const SENDING = 'sending';
    public const DONE = 'done';
    public const CANCELLED = 'cancelled';

    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string(16)', default: 'scheduled')]
    public string $status = self::SCHEDULED;

    /** The wizard's audience answers: target, roles, users, days, server. */
    #[Column(type: 'text', typecast: 'json')]
    public array $audience = [];

    #[Column(type: 'text', typecast: 'json')]
    public array $channels = [];

    #[Column(type: 'string')]
    public string $title = '';

    #[Column(type: 'text')]
    public string $content = '';

    #[Column(type: 'string', nullable: true)]
    public ?string $icon = null;

    #[Column(type: 'string', nullable: true)]
    public ?string $url = null;

    /** People per minute; 0 = everyone in one run. */
    #[Column(type: 'integer', default: 0)]
    public int $rate = 0;

    #[Column(type: 'integer', default: 0)]
    public int $lastUserId = 0;

    #[Column(type: 'integer', default: 0)]
    public int $total = 0;

    #[Column(type: 'integer', default: 0)]
    public int $processed = 0;

    #[Column(type: 'integer', default: 0)]
    public int $reached = 0;

    #[BelongsTo(target: 'User', nullable: true, innerKey: 'author_id', fkAction: 'SET NULL')]
    public ?User $author = null;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $scheduledAt;

    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $finishedAt = null;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $updatedAt = null;

    public function isOpen(): bool
    {
        return in_array($this->status, [self::SCHEDULED, self::SENDING], true);
    }
}
