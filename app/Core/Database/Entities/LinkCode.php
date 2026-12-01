<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use DateTimeImmutable;

/**
 * One-time code a player types in game (`/link CODE`) to attach the game identity
 * to the site account that generated it. Single use, short TTL.
 * Lifecycle: issued → claimed in game → confirmed or rejected by the account owner. A claim with conflict can only be dismissed.
 */
#[Entity(table: 'link_codes')]
#[Table(indexes: [
    new Index(columns: ['code'], unique: true),
    new Index(columns: ['user_id']),
])]
class LinkCode extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string', size: 16)]
    public string $code;

    #[Column(type: 'integer')]
    public int $user_id;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $expiresAt;

    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $usedAt = null;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $createdAt;

    #[Column(type: 'string', size: 32, nullable: true)]
    public ?string $identity_type = null;

    #[Column(type: 'string', size: 64, nullable: true)]
    public ?string $identity_value = null;

    #[Column(type: 'string', size: 64, nullable: true)]
    public ?string $identity_name = null;

    #[Column(type: 'integer', nullable: true)]
    public ?int $server_id = null;

    /** @var array<string, mixed>|null what the merge would bring (LinkMergePreview::build) */
    #[Column(type: 'json', nullable: true, typecast: 'json')]
    public ?array $preview = null;

    #[Column(type: 'boolean', default: false)]
    public bool $conflict = false;

    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $claimedAt = null;

    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $rejectedAt = null;

    public function __construct()
    {
        $this->createdAt = new DateTimeImmutable();
    }
}
