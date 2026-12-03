<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\BelongsTo;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use DateTimeImmutable;

#[Entity(table: 'player_identities')]
#[Table(indexes: [
    new Index(columns: ['type', 'external_ref'], unique: true),
    new Index(columns: ['external_ref']),
])]
#[\Cycle\ORM\Entity\Behavior\Hook(callable: [\Flute\Core\Players\PlayerService::class, 'identityChanged'], events: [
    \Cycle\ORM\Entity\Behavior\Event\Mapper\Command\OnCreate::class,
    \Cycle\ORM\Entity\Behavior\Event\Mapper\Command\OnUpdate::class,
    \Cycle\ORM\Entity\Behavior\Event\Mapper\Command\OnDelete::class,
])]
class PlayerIdentity extends ActiveRecord
{
    public const TYPE_STEAM = 'steam';
    public const TYPE_MINECRAFT = 'minecraft';
    /** Offline-mode (name-derived, UUID v3) Minecraft id: never the same player as a `minecraft` one. */
    public const TYPE_MINECRAFT_OFFLINE = 'minecraft_offline';
    /** Authid of a non-Steam GoldSrc client (ReUnion/dproto): anyone can claim it, never the same player as a `steam` one. */
    public const TYPE_STEAM_OFFLINE = 'steam_offline';
    public const TYPE_USER = 'user';
    public const TYPE_GAME_USER = 'game_user';

    #[Column(type: 'primary')]
    public int $id;

    #[BelongsTo(target: Player::class, innerKey: 'player_id')]
    public Player $player;

    #[Column(type: 'string', size: 32)]
    public string $type;

    #[Column(type: 'string')]
    public string $externalRef;

    /** @var array<string,mixed>|null */
    #[Column(type: 'json', nullable: true, typecast: 'json')]
    public ?array $meta = null;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new DateTimeImmutable();
    }
}
