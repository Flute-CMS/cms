<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use Cycle\ORM\Entity\Behavior;
use DateTimeImmutable;

/**
 * A queued server command: unlike RCON it survives server downtime and is re-checked by the companion plugin before running.
 * A stolen server token cannot forge arbitrary commands, since each row's status is re-checked before execution.
 *
 * Lifecycle: pending → claimed → done | failed | expired; an unconfirmed claim lapses back to pending.
 */
#[Entity(table: 'command_deliveries')]
#[Table(indexes: [
    new Index(columns: ['server_id', 'status']),
    new Index(columns: ['status']),
    new Index(columns: ['claim_token']),
    new Index(columns: ['source_module', 'status', 'created_at']),
    new Index(columns: ['identity_type', 'identity_value', 'status']),
    new Index(columns: ['status', 'updated_at']),
    new Index(columns: ['server_id', 'source_module', 'dedupe_key'], unique: true),
])]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
#[Behavior\UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class CommandDelivery extends ActiveRecord
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_CLAIMED = 'claimed';
    public const STATUS_DONE = 'done';
    public const STATUS_FAILED = 'failed';
    public const STATUS_EXPIRED = 'expired';

    public const KIND_RAW = 'raw';
    public const KIND_ACTION = 'action';

    /** @var list<string> */
    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_CLAIMED,
        self::STATUS_DONE,
        self::STATUS_FAILED,
        self::STATUS_EXPIRED,
    ];

    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'integer')]
    public int $server_id;

    #[Column(type: 'integer', nullable: true)]
    public ?int $player_id = null;

    #[Column(type: 'string')]
    public string $source_module;

    /** The queuing module's own key; one row per (server, source, key). Null = not deduplicated. */
    #[Column(type: 'string', size: 96, nullable: true)]
    public ?string $dedupe_key = null;

    #[Column(type: 'text')]
    public string $command = '';

    #[Column(type: 'string', size: 16, default: self::KIND_RAW)]
    public string $kind = self::KIND_RAW;

    /** Action args (kind=action) plus delivery options such as `delay`. */
    #[Column(type: 'json', nullable: true, typecast: 'json')]
    public ?array $payload = null;

    #[Column(type: 'string', size: 32, nullable: true)]
    public ?string $identity_type = null;

    #[Column(type: 'string', size: 64, nullable: true)]
    public ?string $identity_value = null;

    #[Column(type: 'string', size: 64, nullable: true)]
    public ?string $player_name = null;

    /** Delivered only while the player is in the server's last heartbeat. */
    #[Column(type: 'boolean', default: false)]
    public bool $require_online = false;

    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $notBefore = null;

    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $expiresAt = null;

    #[Column(type: 'string', typecast: 'string')]
    public string $status = self::STATUS_PENDING;

    #[Column(type: 'integer')]
    public int $attempts = 0;

    #[Column(type: 'integer')]
    public int $max_attempts = 3;

    /** Bound on claim; the companion echoes it back so confirmations can't cross claims. */
    #[Column(type: 'string', nullable: true)]
    public ?string $claim_token = null;

    #[Column(type: 'text', nullable: true)]
    public ?string $last_error = null;

    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $claimedAt = null;

    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $executedAt = null;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $updatedAt = null;

    public function isTerminal(): bool
    {
        return in_array($this->status, [self::STATUS_DONE, self::STATUS_FAILED, self::STATUS_EXPIRED], true);
    }
}
