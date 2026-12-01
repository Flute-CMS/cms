<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Entities;

use Cycle\ActiveRecord\ActiveRecord;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table;
use Cycle\Annotated\Annotation\Table\Index;

/**
 * A menu item a module put into the site menu. The row outlives the item, so a deleted item is not brought back.
 */
#[Entity(table: 'module_nav_items')]
#[Table(indexes: [
    new Index(columns: ['module']),
])]
class ModuleNavItem extends ActiveRecord
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string(100)')]
    public string $module;

    #[Column(type: 'integer', name: 'item_id')]
    public int $itemId;
}
