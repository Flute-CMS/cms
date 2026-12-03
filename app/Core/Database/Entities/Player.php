<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\HasMany;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use DateTimeImmutable;

#[Entity(table: 'players')]
#[Table(indexes: [
    new Index(columns: ['last_seen_at']),
])]
class Player extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string', nullable: true)]
    public ?string $name = null;

    #[Column(type: 'datetime')]
    public DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $lastSeenAt = null;

    /** @var PlayerIdentity[] */
    #[HasMany(target: PlayerIdentity::class, outerKey: 'player_id')]
    public array $identities = [];

    public function __construct()
    {
        $this->createdAt = new DateTimeImmutable();
    }

    public function identityOf(string $type): ?PlayerIdentity
    {
        foreach ($this->identities as $identity) {
            if ($identity->type === $type) {
                return $identity;
            }
        }

        if ($this->identities === [] && isset($this->id)) {
            return PlayerIdentity::findOne(['player.id' => $this->id, 'type' => $type]);
        }

        return null;
    }
}
