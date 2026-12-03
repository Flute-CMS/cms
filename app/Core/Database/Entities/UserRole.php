<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\BelongsTo;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use DateTimeImmutable;

#[Entity]
#[Table(indexes: [
    new Index(columns: ['user_id', 'role_id'], unique: true),
    new Index(columns: ['expires_at']),
])]
class UserRole extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[BelongsTo(target: 'User', nullable: false)]
    public User $user;

    #[BelongsTo(target: 'Role', nullable: false)]
    public Role $role;

    /** Temporary assignment: null = permanent, otherwise the moment it lapses. */
    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $expiresAt = null;

    /** When the "expires soon" notice went out for the current period; renewing clears it. */
    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $warnedAt = null;

    /**
     * Rows with the role loaded: a row the ORM wrote itself in this process has no lazy role to resolve.
     *
     * @return list<self>
     */
    public static function ofUser(int $userId): array
    {
        return array_values(self::query()->load('role')->where('user_id', $userId)->fetchAll());
    }
}
