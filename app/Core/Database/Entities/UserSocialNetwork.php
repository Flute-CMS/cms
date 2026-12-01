<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\BelongsTo;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;

#[Entity]
#[Table(indexes: [
    new Index(columns: ['socialNetwork_id', 'value'], unique: true),
])]
// What profiles keep about the account is renewed on every change (UserData).
#[\Cycle\ORM\Entity\Behavior\Hook(callable: [\Flute\Core\Support\UserData::class, 'onEntity'], events: [
    \Cycle\ORM\Entity\Behavior\Event\Mapper\Command\OnCreate::class,
    \Cycle\ORM\Entity\Behavior\Event\Mapper\Command\OnUpdate::class,
    \Cycle\ORM\Entity\Behavior\Event\Mapper\Command\OnDelete::class,
])]
class UserSocialNetwork extends ActiveRecord
{
    /** Kept in `additional` once the identity was attached from a signed-in session, which may not be the owner's. */
    public const LINKED_SIGNED_IN = 'linked_signed_in';

    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $value;

    #[Column(type: 'string', nullable: true)]
    public ?string $url = null;

    #[Column(type: 'string', nullable: true)]
    public ?string $name = null;

    #[Column(type: 'boolean', default: false)]
    public bool $hidden = false;

    #[Column(type: 'datetime', nullable: true)]
    public ?\DateTimeImmutable $linkedAt;

    /** @var array<string, mixed>|null Decoded transparently by the JSON typecast. */
    #[Column(type: 'json', nullable: true, typecast: 'json')]
    public ?array $additional = null;

    #[BelongsTo(target: 'SocialNetwork', nullable: false, cascade: true)]
    public SocialNetwork $socialNetwork;

    #[BelongsTo(target: 'User', nullable: false, cascade: true)]
    public User $user;

    public function __construct()
    {
        $this->linkedAt = new \DateTimeImmutable();
    }

    /** @return array<string, mixed>|null */
    public function getAdditional(): ?array
    {
        return $this->additional;
    }

    /** @param array<string, mixed>|null $additional */
    public function setAdditional(?array $additional): void
    {
        $this->additional = $additional ?: null;
    }

    public function linkedSignedIn(): bool
    {
        return !empty($this->additional[self::LINKED_SIGNED_IN]);
    }
}
