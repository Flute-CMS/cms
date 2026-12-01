<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;
use Cycle\ORM\Entity\Behavior;

/**
 * A cluster of servers banned or managed together; a punishment with scope=group applies to every member.
 */
#[Entity(table: 'server_groups')]
#[Table(indexes: [
    new Index(columns: ['slug'], unique: true),
])]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
#[Behavior\UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class ServerGroup extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $name;

    #[Column(type: 'string')]
    public string $slug;

    #[Column(type: 'string', nullable: true)]
    public ?string $color = null;

    #[Column(type: 'string', nullable: true)]
    public ?string $description = null;

    /** Display order on the servers page; ties fall back to the name. */
    #[Column(type: 'integer', default: 0)]
    public int $position = 0;

    #[Column(type: 'datetime')]
    public \DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    public ?\DateTimeImmutable $updatedAt = null;

    /**
     * @return array<int, string> id => name, for selects/filters.
     */
    public static function options(): array
    {
        $out = [];
        foreach (self::findAll() as $group) {
            if ($group instanceof self) {
                $out[$group->id] = $group->name;
            }
        }

        return $out;
    }
}
