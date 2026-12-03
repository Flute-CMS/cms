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
 * Admin customisation of one in-game menu item, keyed by the contributor's item id; a server row beats the global one
 * in position, labels and, when its `hidden` is set, visibility.
 */
#[Entity(table: 'link_menu_overrides')]
#[Table(indexes: [
    new Index(columns: ['item_id', 'server_id'], unique: true),
])]
#[Behavior\UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class LinkMenuOverride extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string', size: 128)]
    public string $item_id;

    #[Column(type: 'integer', nullable: true)]
    public ?int $server_id = null;

    #[Column(type: 'integer', nullable: true)]
    public ?int $position = null;

    /** null: not set here (a server row follows the global one, a global row shows the item) */
    #[Column(type: 'boolean', nullable: true)]
    public ?bool $hidden = null;

    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $hiddenUntil = null;

    /** @var array<string, string>|null locale → label */
    #[Column(type: 'json', nullable: true, typecast: 'json')]
    public ?array $labels = null;

    #[Column(type: 'datetime', nullable: true)]
    public ?DateTimeImmutable $updatedAt = null;
}
