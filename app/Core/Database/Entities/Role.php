<?php

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\ManyToMany;
use Cycle\ORM\Entity\Behavior;

#[Entity]
#[Behavior\CreatedAt(field: 'createdAt', column: 'created_at')]
#[Behavior\UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class Role extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $name;

    #[Column(type: 'text', nullable: true)]
    public ?string $icon = null;

    #[Column(type: 'string', nullable: true)]
    public ?string $color = null;

    #[Column(type: 'integer', default: 0)]
    public int $priority = 0;

    #[Column(type: 'boolean', default: false)]
    public bool $showIcon = false;

    /** @var list<Permission> */
    #[ManyToMany(target: 'Permission', through: 'RolePermission')]
    public array $permissions = [];

    #[Column(type: 'datetime')]
    public \DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    public ?\DateTimeImmutable $updatedAt = null;

    /** By id, the one this request already loaded first: rows that name a role each ask once per role. */
    public static function byId(int $id): ?self
    {
        $loaded = orm()->getHeap()->find('role', ['id' => $id]);

        return $loaded instanceof self ? $loaded : self::findByPK($id);
    }

    public function addPermission(Permission $permission): void
    {
        if (!in_array($permission, $this->permissions, true)) {
            $this->permissions[] = $permission;
        }
    }

    public function hasPermission(Permission $permission): bool
    {
        return in_array($permission, $this->permissions, true);
    }

    public function removePermission(Permission $permission): void
    {
        $this->permissions = array_values(array_filter($this->permissions, static fn($p) => $p !== $permission));
    }

    public function clearPermissions(): void
    {
        $this->permissions = [];
    }
}
